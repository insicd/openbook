<?php

namespace Tests\Feature\Rest;

use App\Application\Services\CommunityRegistrar;
use App\Application\Services\InstanceRelayActor;
use App\Application\Services\MessageComposer;
use App\Domain\Accounts\User;
use App\Domain\Events\Event;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class MessageTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    private User $alice;

    private User $bob;

    private string $url;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        Queue::fake();
        Http::preventStrayRequests();
        $this->alice = $this->createFullAccount('alice');
        $this->bob = $this->createFullAccount('bob');
        $this->url = '/rest/v1/persons/'.$this->bob->actor->id.'/messages';
        Passport::actingAs($this->alice, ['api'], 'rest');
        $this->withToken('test-token');
    }

    public function test_both_routes_reuse_the_chat_without_advancing_reads(): void
    {
        $first = $this->postJson($this->url, ['messageContent' => ' Ciao '])->assertCreated()
            ->assertJsonPath('messageAuthor.personId', $this->alice->actor->id)
            ->assertJsonPath('messageContent', 'Ciao')->assertJsonMissingPath('messageShare')
            ->assertJsonStructure(['messageId', 'messageConversationId', 'messagePublishedAt', 'messageReceivedAt']);
        $this->assertTrue($first->headers->hasCacheControlDirective('no-store'));
        $id = $first->json('messageConversationId');
        $this->assertSame(Notification::TYPE_DIRECT_MESSAGE, Notification::sole()->type);
        $stored = Post::findOrFail($first->json('messageId'));
        $first->assertJsonPath('messagePublishedAt', $stored->published_at->toISOString())
            ->assertJsonPath('messageReceivedAt', $stored->created_at->toISOString());
        $incoming = app(MessageComposer::class)->send($this->bob->actor, $this->alice->actor, 'Unread');
        foreach ([$this->url, "/rest/v1/conversations/$id/messages"] as $url) {
            $reply = $this->postJson($url, ['messageContent' => 'Reply'])->assertCreated()->assertJsonPath('messageConversationId', $id);
            $this->assertDatabaseHas('posts', ['id' => $reply->json('messageId'), 'conversation_id' => $id, 'visibility' => 'direct']);
        }
        $this->assertDatabaseCount('conversations', 1);
        $this->assertDatabaseCount('conversation_reads', 0);
        $this->assertDatabaseHas('notifications', ['notifiable_id' => $incoming->id, 'read_at' => null]);
        $this->getJson('/rest/v1/posts/'.$first->json('messageId'))->assertNotFound();
    }

    public function test_each_share_is_returned_and_notified_without_exposing_the_message_text(): void
    {
        $carol = $this->createFullAccount('carol')->actor;
        $post = Post::create(['actor_id' => $carol->id, 'body' => 'Original', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $event = Event::create(['actor_id' => $carol->id, 'uri' => 'https://openbook.test/events/1',
            'name' => 'Art', 'status' => 'scheduled', 'visibility' => 'public', 'start_at' => now()->addDay()]);
        Hashtag::create(['name' => 'foto']);
        $url = $this->url;
        foreach ([
            ['shareType' => 'hashtag', 'hashtagName' => 'foto'],
            ['shareType' => 'post', 'postId' => $post->id],
            ['shareType' => 'event', 'eventId' => $event->id],
            ['shareType' => 'person', 'personId' => $carol->id],
        ] as $share) {
            $response = $this->postJson($url, ['messageShare' => $share])->assertCreated()
                ->assertJsonPath('messageContent', '')->assertJsonPath('messageShare', $share);
            $url = '/rest/v1/conversations/'.$response->json('messageConversationId').'/messages';
        }
        $this->postJson($url, ['messageContent' => 'Private note', 'messageShare' => $share])->assertCreated()
            ->assertJsonPath('messageContent', 'Private note')->assertJsonPath('messageShare', $share);
        Passport::actingAs($this->bob, ['api'], 'rest');
        $this->getJson('/rest/v1/me/notifications')->assertOk()->assertJsonCount(5)
            ->assertJsonPath('0.notificationType', 'contentShared')->assertJsonPath('0.notificationShare', $share)
            ->assertJsonPath('0.notificationActor.personId', $this->alice->actor->id)->assertDontSee('Private note');
        $this->assertDatabaseCount('hashtag_follows', 0);
        $this->assertDatabaseCount('post_hashtags', 0);
    }

    public static function sharedProfileTypes(): array
    {
        return [[Actor::TYPE_APPLICATION], [Actor::TYPE_GROUP], [Actor::TYPE_FEED]];
    }

    #[DataProvider('sharedProfileTypes')]
    public function test_remote_profiles_can_be_shared_until_suspended(string $type): void
    {
        $actor = $this->createRemoteActor($type, 'social.example', ['type' => $type]);
        $share = ['shareType' => 'person', 'personId' => $actor->id];
        $response = $this->postJson($this->url, ['messageShare' => $share])->assertCreated()
            ->assertJsonPath('messageShare', $share);
        $url = '/rest/v1/conversations/'.$response->json('messageConversationId').'/messages';

        Passport::actingAs($this->bob, ['api'], 'rest');
        $this->getJson($url)->assertOk()->assertJsonPath('0.messageShare', $share);
        $this->getJson('/rest/v1/me/notifications')->assertOk()->assertJsonPath('0.notificationShare', $share);
        $actor->update(['remote_suspended' => true]);
        $this->getJson($url)->assertOk()->assertJsonMissingPath('0.messageShare');
        $this->getJson('/rest/v1/me/notifications')->assertOk()->assertJsonMissingPath('0.notificationShare');
        $this->postJson($url, ['messageShare' => $share])->assertUnprocessable();
    }

    public function test_local_community_must_be_public_and_the_instance_relay_is_not_a_profile(): void
    {
        $club = app(CommunityRegistrar::class)->register($this->alice, ['slug' => 'public-club', 'name' => 'Club']);
        $share = ['shareType' => 'person', 'personId' => $club->actor->id];
        $this->postJson($this->url, ['messageShare' => $share])->assertCreated()->assertJsonPath('messageShare', $share);
        $club->update(['is_private' => true]);
        $this->getJson('/rest/v1/me/conversations')->assertOk()->assertJsonMissingPath('0.conversationLastMessage.messageShare');
        $this->postJson($this->url, ['messageShare' => $share])->assertUnprocessable();
        $share['personId'] = app(InstanceRelayActor::class)->getOrCreate()->id;
        $this->postJson($this->url, ['messageShare' => $share])->assertUnprocessable();
    }

    public function test_invalid_inputs_never_send_text_or_create_a_chat_or_tag(): void
    {
        $tag = ['shareType' => 'hashtag', 'hashtagName' => 'foto'];
        Hashtag::create(['name' => 'foto']);
        foreach ([[], ['messageContent' => '   '], ['messageContent' => "\u{00a0}"], ['messageContent' => 123], ['messageContent' => str_repeat('x', 5001)],
            ['messageContent' => null, 'messageShare' => $tag], ['messageContent' => 'Hi', 'recipient' => 'other']] as $payload) {
            $this->postJson($this->url, $payload)->assertUnprocessable();
        }
        foreach ([null, [], 'invalid', [$tag], $tag + ['url' => 'https://example.test/'],
            ['shareType' => 'hashtag', 'hashtagName' => 'unknown'], ['shareType' => 'hashtag', 'hashtagName' => '#Foto'],
            ['shareType' => 'person', 'postId' => $this->bob->actor->id], ['shareType' => 'Post', 'postId' => (string) Str::uuid()],
            ['shareType' => 'post', 'postId' => (string) Str::uuid()], ['shareType' => 'event', 'eventId' => 'bad']] as $share) {
            $this->postJson($this->url, ['messageContent' => 'Do not send', 'messageShare' => $share])
                ->assertUnprocessable()->assertJsonValidationErrors('messageShare');
        }
        $this->post($this->url, ['messageContent' => 'Text'])->assertStatus(415);
        $this->call('POST', $this->url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_AUTHORIZATION' => 'Bearer test-token'], '{')
            ->assertStatus(400);
        $this->assertDatabaseCount('hashtags', 1);
        $this->assertDatabaseCount('posts', 0);
        $this->assertDatabaseCount('conversations', 0);
        $this->assertDatabaseCount('notifications', 0);
    }

    public function test_unavailable_shares_and_private_messages_cannot_be_forwarded(): void
    {
        $other = $this->createFullAccount('carol')->actor;
        $private = Post::create(['actor_id' => $other->id, 'body' => 'Private', 'visibility' => 'followers',
            'status' => 'published', 'published_at' => now()]);
        $incoming = app(MessageComposer::class)->send($other, $this->alice->actor, 'Private message');
        $event = Event::create(['actor_id' => $this->alice->actor->id, 'uri' => 'https://openbook.test/events/private',
            'name' => 'Invitation', 'status' => 'scheduled', 'visibility' => 'direct', 'start_at' => now()->addDay()]);

        foreach ([
            ['shareType' => 'post', 'postId' => $private->id],
            ['shareType' => 'post', 'postId' => $incoming->id],
            ['shareType' => 'event', 'eventId' => $event->id],
        ] as $share) {
            $this->postJson($this->url, ['messageContent' => 'Do not send', 'messageShare' => $share])
                ->assertUnprocessable()->assertJsonValidationErrors('messageShare')->assertDontSee('quoted_');
        }
        $this->assertDatabaseCount('posts', 2);
        $this->assertDatabaseCount('conversations', 1);
    }

    public function test_both_routes_enforce_membership_and_current_permissions(): void
    {
        $payload = ['messageContent' => 'Hi'];
        $id = $this->postJson($this->url, $payload)->assertCreated()->json('messageConversationId');
        $chat = "/rest/v1/conversations/$id/messages";
        $this->bob->settings->update(['direct_message_policy' => 'nobody']);
        $this->postJson($chat, $payload)->assertForbidden();
        $this->postJson($this->url, $payload)->assertForbidden();
        $this->postJson('/rest/v1/persons/'.$this->alice->actor->id.'/messages', $payload)->assertForbidden();
        $this->postJson('/rest/v1/persons/'.Str::uuid().'/messages', $payload)->assertNotFound();
        $this->postJson('/rest/v1/conversations/'.Str::uuid().'/messages', $payload)->assertNotFound();
        $this->alice->forceFill(['email_verified_at' => null])->save();
        $this->postJson($chat, $payload)->assertForbidden()->assertJsonPath('code', 'emailVerificationRequired');
        Passport::actingAs($this->createFullAccount('carol'), ['api'], 'rest');
        $this->postJson($chat, $payload)->assertNotFound();
        Passport::actingAs($this->bob, [], 'rest');
        $this->postJson($chat, $payload)->assertForbidden();
        $this->withoutHeader('Authorization')->postJson($chat, $payload)->assertUnauthorized();
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_sharing_to_a_remote_application_uses_the_federated_delivery_flow(): void
    {
        $bot = $this->createRemoteActor('bot', 'remote.example', ['type' => Actor::TYPE_APPLICATION]);
        Hashtag::create(['name' => 'foto']);
        $this->postJson('/rest/v1/persons/'.$bot->id.'/messages', [
            'messageContent' => '   ', 'messageShare' => ['shareType' => 'hashtag', 'hashtagName' => 'foto'],
        ])->assertCreated()->assertJsonPath('messageContent', '');
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['object']['to'] === [$bot->uri]
            && $job->activity['object']['attachment'][0]['name'] === '#foto');
        Http::assertNothingSent();
    }
}

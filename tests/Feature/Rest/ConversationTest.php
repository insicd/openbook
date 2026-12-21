<?php

namespace Tests\Feature\Rest;

use App\Application\Services\ConversationResolver;
use App\Application\Services\MessageComposer;
use App\Domain\Accounts\User;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase, UsesPassportKeys;

    private User $alice;

    private User $bob;

    private MessageComposer $composer;

    private const URL = '/rest/v1/conversations/';

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        Queue::fake();
        Http::preventStrayRequests();
        $this->alice = $this->createFullAccount('alice');
        $this->bob = $this->createFullAccount('bob');
        $this->composer = app(MessageComposer::class);
        Passport::actingAs($this->bob, ['api'], 'rest');
        $this->withToken('test-token');
    }

    public function test_detail_is_private_conditional_and_rechecks_send_permission_and_the_last_share(): void
    {
        $post = Post::create(['actor_id' => $this->alice->actor->id, 'body' => 'Original', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $message = $this->composer->send($this->alice->actor, $this->bob->actor, 'Hello', shareIds: ['quoted_post_id' => $post->id]);
        $url = self::URL.$message->conversation_id;
        $detail = $this->getJson($url)->assertOk()->assertHeader('Vary', 'Authorization')
            ->assertJsonPath('conversationType', 'individual')->assertJsonPath('conversationId', $message->conversation_id)
            ->assertJsonPath('conversationCanSend', true)->assertJsonPath('conversationUnread', true)
            ->assertJsonPath('conversationLastReadMessageId', null)
            ->assertJsonPath('conversationLastMessage.messageId', $message->id)
            ->assertJsonPath('conversationLastMessage.messageContent', 'Hello')
            ->assertJsonPath('conversationLastMessage.messageAuthor.personId', $this->alice->actor->id)
            ->assertJsonPath('conversationLastMessage.messageShare', ['shareType' => 'post', 'postId' => $post->id]);
        $this->assertEqualsCanonicalizing([$this->alice->actor->id, $this->bob->actor->id], $detail->json('conversationParticipants.*.personId'));
        $headers = ['If-None-Match' => $detail->headers->get('ETag')];
        $this->getJson($url, $headers)->assertNotModified();
        $this->assertDatabaseCount('conversation_reads', 0);
        $this->assertFalse(Notification::sole()->isRead());

        $post->update(['visibility' => 'followers']);
        $changed = $this->getJson($url, $headers)->assertOk()->assertJsonMissingPath('conversationLastMessage.messageShare')
            ->assertDontSee($post->id);
        $this->alice->settings->update(['direct_message_policy' => 'nobody']);
        $this->getJson($url, ['If-None-Match' => $changed->headers->get('ETag')])->assertOk()->assertJsonPath('conversationCanSend', false);

        Passport::actingAs($this->createFullAccount('carol'), ['api'], 'rest');
        $this->getJson($url, $headers)->assertNotFound()->assertDontSee('Hello');
        $this->patchJson($url, ['conversationLastReadMessageId' => $message->id])->assertNotFound();
        $this->patchJson($url, [])->assertNotFound();
        $this->getJson(self::URL.Str::uuid())->assertNotFound();
        $this->withoutHeader('Authorization')->getJson($url, $headers)->assertUnauthorized();
    }

    public function test_partial_reads_are_monotonic_private_and_follow_arrival_order(): void
    {
        $this->freezeSecond();
        $alice = $this->alice->actor;
        $bob = $this->bob->actor;
        $first = $this->composer->send($alice, $bob, 'First');
        $second = $this->composer->send($alice, $bob, '', shareIds: ['quoted_hashtag_id' => Hashtag::create(['name' => 'foto'])->id]);
        $second->update(['published_at' => now()->subDay()]);
        $url = self::URL.$first->conversation_id;
        $this->getJson($url)->assertOk()->assertJsonPath('conversationLastMessage.messageId', $second->id);
        $patch = fn ($id) => $this->patchJson($url, ['conversationLastReadMessageId' => $id])->assertOk()
            ->assertJsonPath('conversationLastReadMessageId', $id);
        $partial = $patch($first->id)->assertJsonPath('conversationUnread', true);
        $this->assertTrue($partial->headers->hasCacheControlDirective('no-store'));
        $this->assertTrue(Notification::where('notifiable_id', $first->id)->sole()->isRead());
        $this->assertFalse(Notification::where('notifiable_id', $second->id)->sole()->isRead());
        $patch($second->id)->assertJsonPath('conversationUnread', false);
        $revision = $this->bob->fresh()->notifications_revision;
        foreach ([$second->id, $first->id] as $id) {
            $this->patchJson($url, ['conversationLastReadMessageId' => $id])->assertOk()
                ->assertJsonPath('conversationLastReadMessageId', $second->id)->assertJsonPath('conversationUnread', false);
        }
        $this->assertSame($revision, $this->bob->fresh()->notifications_revision);
        $this->assertSame(0, Notification::whereNull('read_at')->count());
        Passport::actingAs($this->alice, ['api'], 'rest');
        $this->getJson($url)->assertOk()->assertJsonPath('conversationLastReadMessageId', null)
            ->assertJsonPath('conversationUnread', false)
            ->assertJsonPath('conversationLastMessage.messageAuthor.personId', $alice->id);
    }

    public function test_only_an_incoming_visible_message_in_the_same_chat_can_advance_the_cursor(): void
    {
        $incoming = $this->composer->send($this->alice->actor, $this->bob->actor, 'Hidden');
        $own = $this->composer->send($this->bob->actor, $this->alice->actor, 'Reply');
        $other = $this->composer->send($this->createFullAccount('carol')->actor, $this->bob->actor, 'Other');
        $incoming->update(['status' => Post::STATUS_DELETED]);
        $url = self::URL.$incoming->conversation_id;
        foreach ([null, 'bad', (string) Str::uuid(), $own->id, $other->id, $incoming->id] as $id) {
            $this->patchJson($url, ['conversationLastReadMessageId' => $id])->assertUnprocessable()
                ->assertJsonValidationErrors('conversationLastReadMessageId');
        }
        $this->patchJson($url, ['conversationLastReadMessageId' => $incoming->id, 'conversationUnread' => false])
            ->assertUnprocessable()->assertJsonValidationErrors('conversationUnread');
        $this->assertDatabaseCount('conversation_reads', 0);
    }

    public function test_empty_chat_has_no_last_message_and_unverified_accounts_cannot_send(): void
    {
        $chat = app(ConversationResolver::class)->findOrCreate($this->alice->actor, $this->bob->actor);
        $this->bob->forceFill(['email_verified_at' => null])->save();
        $this->getJson(self::URL.$chat->id)->assertOk()->assertJsonPath('conversationLastMessage', null)
            ->assertJsonPath('conversationUnread', false)->assertJsonPath('conversationCanSend', false);
    }

    public function test_history_pages_in_both_directions_by_arrival_without_marking_read(): void
    {
        $this->freezeSecond();
        $messages = collect(range(1, 5))->map(fn ($i) => $this->composer->send($this->alice->actor, $this->bob->actor, "Text $i"));
        $ids = $messages->pluck('id')->all();
        $this->travel(1)->second();
        $late = $this->composer->send($this->bob->actor, $this->alice->actor, 'Late');
        $late->update(['published_at' => now()->subDay()]);
        $ids[] = $late->id;
        $url = self::URL.$late->conversation_id.'/messages';
        $page = function (string $query, array $expected, ?string $next = null) use ($url) {
            $response = $this->getJson($url.'?limit=2'.$query)->assertOk();
            $this->assertSame($expected, $response->json('*.messageId'));
            if ($next === null) {
                $response->assertHeaderMissing('Link');
            } else {
                $response->assertHeader('Link', '<'.url($url).'?limit=2&'.$next.'>; rel="next"');
            }
        };
        $page('', [$ids[4], $ids[5]], 'before='.$ids[4]);
        $page('&before='.$ids[4], [$ids[2], $ids[3]], 'before='.$ids[2]);
        $page('&before='.$ids[2], [$ids[0], $ids[1]]);
        $page('&after='.$ids[1], [$ids[2], $ids[3]], 'after='.$ids[3]);
        $page('&after='.$ids[3], [$ids[4], $ids[5]]);
        $page('&after='.$ids[5], []);
        $page('&before='.$ids[0], []);
        $this->assertDatabaseCount('conversation_reads', 0);
        $this->assertSame(0, Notification::whereNotNull('read_at')->count());
    }

    public function test_history_checks_membership_and_share_visibility_before_revalidation(): void
    {
        $post = Post::create(['actor_id' => $this->alice->actor->id, 'body' => 'Original', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $message = $this->composer->send($this->alice->actor, $this->bob->actor, 'Hello', shareIds: ['quoted_post_id' => $post->id]);
        $url = self::URL.$message->conversation_id.'/messages';
        $response = $this->getJson($url)->assertOk()->assertHeader('Vary', 'Authorization')
            ->assertJsonPath('0.messageShare.postId', $post->id);
        $headers = ['If-None-Match' => $response->headers->get('ETag')];
        $this->getJson($url, $headers)->assertNotModified();
        $post->update(['visibility' => 'followers']);
        $this->getJson($url, $headers)->assertOk()->assertJsonMissingPath('0.messageShare')->assertDontSee($post->id);
        $this->assertDatabaseCount('conversation_reads', 0);
        $this->assertFalse(Notification::sole()->isRead());

        Passport::actingAs($this->createFullAccount('carol'), ['api'], 'rest');
        $this->getJson($url, $headers)->assertNotFound()->assertDontSee('Hello');
        $this->getJson($url.'?before=bad')->assertNotFound();
    }

    public function test_history_rejects_invalid_or_unavailable_cursors(): void
    {
        $deleted = $this->composer->send($this->alice->actor, $this->bob->actor, 'Deleted');
        $deleted->update(['status' => Post::STATUS_DELETED]);
        $other = $this->composer->send($this->createFullAccount('carol')->actor, $this->bob->actor, 'Other');
        $url = self::URL.$deleted->conversation_id.'/messages';
        $this->getJson($url)->assertOk()->assertExactJson([]);
        foreach (['before', 'after'] as $key) {
            foreach (['', 'bad', Str::uuid(), $deleted->id, $other->id] as $id) {
                $this->getJson($url."?$key=$id")->assertUnprocessable()->assertJsonValidationErrors($key);
            }
        }
        $valid = $this->composer->send($this->alice->actor, $this->bob->actor, 'Valid');
        foreach (["before=$valid->id&after=$valid->id", 'limit=0', 'limit=101', 'page=1'] as $query) {
            $this->getJson($url.'?'.$query)->assertUnprocessable();
        }
    }
}

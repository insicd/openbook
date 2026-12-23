<?php

namespace Tests\Feature\Rest;

use App\Application\Services\ConversationResolver;
use App\Application\Services\MessageComposer;
use App\Domain\Accounts\User;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\RemoteActorDeletionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class ConversationTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    private User $alice;

    private User $bob;

    private MessageComposer $composer;

    private const INBOX = '/rest/v1/me/conversations';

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

    public function test_remote_deletion_keeps_history_and_redacts_the_participant_before_cache_validation(): void
    {
        $this->withHeader('Accept-Language', 'en');
        $remote = $this->createRemoteActor('formercontact');
        $sent = $this->composer->send($this->bob->actor, $remote, 'My message');
        $url = self::URL.$sent->conversation_id;
        $before = $this->getJson($url)->assertOk()->assertJsonPath('conversationCanSend', true);
        $this->assertSame(['active', 'active'], $before->json('conversationParticipants.*.personStatus'));
        $remote->update(['remote_suspended' => true]);
        $suspended = $this->getJson($url)->assertOk()->assertJsonPath('conversationCanSend', false);
        $this->assertContains('inactive', $suspended->json('conversationParticipants.*.personStatus'));

        $this->assertTrue(app(RemoteActorDeletionService::class)->delete($remote));
        $detail = $this->getJson($url, ['If-None-Match' => $suspended->headers->get('ETag')])->assertOk()
            ->assertJsonPath('conversationCanSend', false)->assertJsonPath('conversationLastMessage.messageId', $sent->id)
            ->assertDontSee('deleted-')->assertDontSee('deleted.invalid')->assertDontSee('formercontact');
        $participant = collect($detail->json('conversationParticipants'))->firstWhere('personId', $remote->id);
        $this->assertSame('deleted', $participant['personStatus']);
        $this->assertSame(__('openbook.messages.deleted_user', [], 'en'), $participant['personName']);
        $this->getJson($url, ['Accept-Language' => 'fi-FI'])
            ->assertOk()->assertHeader('Content-Language', 'fi')
            ->assertJsonFragment(['personName' => __('openbook.messages.deleted_user', [], 'fi')]);
        $this->assertSame('', $participant['personUsername']);
        $this->assertSame('', $participant['personDomain']);
        $this->assertArrayNotHasKey('personAvatar', $participant);
        $this->assertSame($detail->json(), $this->getJson(self::INBOX)->assertOk()->json('0'));
        $this->getJson($url.'/messages')->assertOk()->assertJsonPath('0.messageContent', 'My message');
        $this->getJson('/rest/v1/persons/'.$remote->id)->assertNotFound();
        $this->postJson($url.'/messages', ['messageContent' => 'Blocked'])->assertForbidden();
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_deleted_remote_sender_leaves_an_empty_read_only_conversation(): void
    {
        $remote = $this->createRemoteActor('removedsender');
        $resolver = app(ConversationResolver::class);
        $chat = $resolver->findOrCreate($this->bob->actor, $remote);
        Post::create(['actor_id' => $remote->id, 'conversation_id' => $chat->id, 'body' => 'Removed',
            'visibility' => Post::VISIBILITY_DIRECT, 'status' => Post::STATUS_PUBLISHED, 'published_at' => now()]);
        $resolver->touch($chat, now());
        $this->assertTrue(app(RemoteActorDeletionService::class)->delete($remote));

        $this->getJson(self::INBOX)->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.conversationId', $chat->id)->assertJsonPath('0.conversationLastMessage', null)
            ->assertJsonPath('0.conversationCanSend', false)->assertJsonPath('0.conversationUnread', false)
            ->assertJsonFragment(['personStatus' => 'deleted'])->assertDontSee('deleted.invalid');
        $this->getJson(self::URL.$chat->id.'/messages')->assertOk()->assertJsonCount(0);
        $this->postJson('/rest/v1/persons/'.$remote->id.'/messages', ['messageContent' => 'Blocked'])->assertNotFound();
    }

    public function test_detail_is_private_conditional_and_rechecks_send_permission_and_the_last_share(): void
    {
        $post = Post::create(['actor_id' => $this->alice->actor->id, 'body' => 'Original', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $message = $this->composer->send($this->alice->actor, $this->bob->actor, 'Hello', shareIds: ['quoted_post_id' => $post->id]);
        $url = self::URL.$message->conversation_id;
        $detail = $this->getJson($url)->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language')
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

    public function test_migration_realigns_only_outgoing_read_positions_and_preserves_unread_messages(): void
    {
        $this->freezeSecond();
        $first = $this->composer->send($this->alice->actor, $this->bob->actor, 'First');
        $reply = $this->composer->send($this->bob->actor, $this->alice->actor, 'Reply');
        $later = $this->composer->send($this->alice->actor, $this->bob->actor, 'Still unread');
        $later->update(['published_at' => now()->subDay()]);
        foreach ([[$this->alice, $first], [$this->bob, $reply]] as [$user, $outgoing]) {
            DB::table('conversation_reads')->insert([
                'conversation_id' => $first->conversation_id, 'user_id' => $user->id,
                'last_read_at' => $outgoing->created_at, 'last_read_message_id' => $outgoing->id,
            ]);
        }

        $migration = require database_path('migrations/2026_12_22_000002_realign_conversation_read_positions.php');
        $migration->up();
        $migration->up();
        $this->assertDatabaseHas('conversation_reads', ['user_id' => $this->alice->id,
            'last_read_message_id' => null, 'last_read_at' => null]);
        $this->getJson(self::INBOX)->assertOk()->assertJsonPath('0.conversationLastReadMessageId', $first->id);
        $url = self::URL.$first->conversation_id;
        $this->getJson($url)->assertOk()->assertJsonPath('conversationLastReadMessageId', $first->id)
            ->assertJsonPath('conversationUnread', true);
        $this->patchJson($url, ['conversationLastReadMessageId' => $first->id])->assertOk()
            ->assertJsonPath('conversationUnread', true);
        $this->patchJson($url, ['conversationLastReadMessageId' => $later->id])->assertOk()
            ->assertJsonPath('conversationUnread', false);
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
        $response = $this->getJson($url)->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language')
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

    public function test_inbox_is_private_and_pages_by_activity_then_id(): void
    {
        $this->freezeSecond();
        $carol = $this->createFullAccount('carol')->actor;
        $alice = $this->alice->actor;
        $bob = $this->bob->actor;
        $empty = app(ConversationResolver::class)->findOrCreate($alice, $bob);
        $foreign = $this->composer->send($alice, $carol, 'Private');
        $this->getJson(self::INBOX)->assertOk()->assertExactJson([]);
        foreach ([$foreign->conversation_id, $empty->id, Str::uuid(), 'bad'] as $id) {
            $this->getJson(self::INBOX.'?after='.$id)->assertUnprocessable()->assertJsonValidationErrors('after');
        }

        $first = $this->composer->send($alice, $bob, 'One');
        $second = $this->composer->send($bob, $carol, 'Two');
        $ids = [$first->conversation_id, $second->conversation_id];
        rsort($ids);
        $next = self::INBOX.'?limit=1&after='.$ids[0];
        $this->getJson(self::INBOX.'?limit=1')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.conversationId', $ids[0])->assertHeader('Link', '<'.url($next).'>; rel="next"');
        $this->getJson($next)->assertOk()->assertJsonCount(1)->assertJsonPath('0.conversationId', $ids[1])->assertHeaderMissing('Link');

        $this->travel(1)->second();
        $latest = $this->composer->send($alice, $bob, 'Three');
        $this->patchJson(self::URL.$first->conversation_id, ['conversationLastReadMessageId' => $first->id])->assertOk();
        $response = $this->getJson(self::INBOX)->assertOk()->assertJsonCount(2)->assertDontSee('Private')
            ->assertJsonPath('0.conversationLastMessage.messageId', $latest->id)
            ->assertJsonPath('0.conversationLastReadMessageId', $first->id)->assertJsonPath('0.conversationUnread', true)
            ->assertJsonPath('1.conversationUnread', false)->assertJsonPath('1.conversationLastReadMessageId', null);
        $this->assertSame($this->getJson(self::URL.$first->conversation_id)->json(), $response->json('0'));
        $latest->update(['status' => Post::STATUS_DELETED]);
        $this->getJson(self::INBOX)->assertOk()->assertJsonPath('0.conversationLastMessage.messageId', $first->id)
            ->assertJsonPath('0.conversationUnread', false);
        $first->update(['status' => Post::STATUS_DELETED]);
        $this->getJson(self::INBOX)->assertOk()->assertJsonPath('0.conversationLastMessage', null);
    }

    public function test_inbox_rechecks_visibility_before_304_and_preserves_read_state(): void
    {
        $post = Post::create(['actor_id' => $this->alice->actor->id, 'body' => 'Original', 'visibility' => 'public',
            'status' => 'published', 'published_at' => now()]);
        $this->composer->send($this->alice->actor, $this->bob->actor, 'Hello', shareIds: ['quoted_post_id' => $post->id]);
        $response = $this->getJson(self::INBOX)->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language')
            ->assertJsonPath('0.conversationLastMessage.messageShare.postId', $post->id);
        $headers = ['If-None-Match' => $response->headers->get('ETag')];
        $this->getJson(self::INBOX, $headers)->assertNotModified();
        $post->update(['visibility' => 'followers']);
        $this->getJson(self::INBOX, $headers)->assertOk()->assertJsonMissingPath('0.conversationLastMessage.messageShare')->assertDontSee($post->id);
        $this->assertDatabaseCount('conversation_reads', 0);
        $this->assertFalse(Notification::sole()->isRead());
        Passport::actingAs($this->createFullAccount('carol'), ['api'], 'rest');
        $this->getJson(self::INBOX, $headers)->assertOk()->assertExactJson([]);
        $this->withoutHeader('Authorization')->getJson(self::INBOX, $headers)->assertUnauthorized();
    }

    public function test_inbox_batches_profiles_permissions_shares_and_read_state(): void
    {
        $tag = Hashtag::create(['name' => 'foto']);
        $expected = [];
        foreach (range(1, 8) as $i) {
            $person = $this->createFullAccount('person'.$i);
            $person->settings->update(['direct_message_policy' => 'followers']);
            $accepted = $i % 2 === 0;
            Follow::create(['follower_id' => $this->bob->actor->id, 'following_id' => $person->actor->id,
                'status' => $accepted ? Follow::STATUS_ACCEPTED : Follow::STATUS_PENDING, 'requested_at' => now()]);
            $message = $this->composer->send($person->actor, $this->bob->actor, '', shareIds: ['quoted_hashtag_id' => $tag->id]);
            $expected[$message->conversation_id] = $accepted;
        }
        $this->getJson(self::INBOX)->assertOk();
        $queries = function (int $limit) use ($expected) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $response = $this->getJson(self::INBOX.'?limit='.$limit)->assertOk()->assertJsonCount($limit);
            DB::disableQueryLog();
            foreach ($response->json() as $chat) {
                $this->assertSame($expected[$chat['conversationId']], $chat['conversationCanSend']);
                $this->assertSame('foto', $chat['conversationLastMessage']['messageShare']['hashtagName']);
                $this->assertTrue($chat['conversationUnread']);
            }

            return count(DB::getQueryLog());
        };
        $this->assertSame($queries(1), $queries(8));
    }
}

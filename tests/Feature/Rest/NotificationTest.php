<?php

namespace Tests\Feature\Rest;

use App\Application\Services\MessageComposer;
use App\Application\Services\NotificationCreator;
use App\Domain\Accounts\User;
use App\Domain\Comments\Comment;
use App\Domain\Events\Event;
use App\Domain\Notifications\Notification;
use App\Domain\Notifications\PushNotification;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class NotificationTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase, UsesPassportKeys;

    private const URL = '/rest/v1/me/notifications';

    private User $recipient;

    private User $sender;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        $this->recipient = $this->createFullAccount('recipient');
        $this->sender = $this->createFullAccount('sender');
        Passport::actingAs($this->recipient, ['api'], 'rest');
        // Symfony test requests otherwise send English even when the client omits the header.
        $this->withServerVariables(['HTTP_ACCEPT_LANGUAGE' => null]);
        $this->withToken('test-token');
        Http::preventStrayRequests();
    }

    public function test_notification_language_is_negotiated_per_request_before_cache_validation(): void
    {
        $this->recipient->settings()->update(['locale' => 'it']);
        $notification = $this->notify($this->postBySender());
        $original = app()->getLocale();

        $first = $this->getJson(self::URL, ['Accept-Language' => 'en-US;q=0.5, fi-FI;q=0.9'])
            ->assertOk()->assertHeader('Content-Language', 'fi')
            ->assertJsonPath('0.notificationMessage', $notification->message('fi'));
        $this->assertSame($original, app()->getLocale());
        $etag = $first->headers->get('ETag');
        $this->getJson(self::URL, ['Accept-Language' => 'fi', 'If-None-Match' => $etag])
            ->assertNotModified()
            ->assertHeader('Vary', 'Authorization, Accept-Language');
        $this->getJson(self::URL, ['If-None-Match' => $etag])
            ->assertOk()->assertHeader('Content-Language', 'it')
            ->assertJsonPath('0.notificationMessage', $notification->message('it'));
        $this->assertSame('it', $this->recipient->fresh()->settings->locale);
    }

    public function test_changing_language_refreshes_cached_metadata_even_when_the_list_is_empty(): void
    {
        $first = $this->getJson(self::URL, ['Accept-Language' => 'en'])->assertOk()->assertExactJson([]);
        $this->getJson(self::URL, ['Accept-Language' => 'it', 'If-None-Match' => $first->headers->get('ETag')])
            ->assertOk()->assertHeader('Content-Language', 'it')->assertExactJson([]);
    }

    public function test_unsupported_and_excluded_languages_fall_back_to_account_then_instance(): void
    {
        $this->recipient->settings()->update(['locale' => 'it']);
        $notification = $this->notify($this->postBySender());
        app()->setLocale('en');

        $cases = [
            'de-DE, fi;q=0' => 'it',
            'de-DE, it;q=0' => 'en',
            'fr, en-GB;q=0.5' => 'en',
            '*' => 'it',
            '*, fi;q=0.5' => 'it',
            '*, it;q=0' => 'en',
        ];
        foreach ($cases as $header => $expected) {
            $this->getJson(self::URL, ['Accept-Language' => $header])
                ->assertOk()->assertHeader('Content-Language', $expected)
                ->assertJsonPath('0.notificationMessage', $notification->message($expected));
        }
    }

    public function test_the_list_uses_after_and_link_without_marking_notifications_or_consuming_push(): void
    {
        $post = $this->postBySender();
        $this->freezeSecond();
        $older = $this->notify($post);
        $older->forceFill(['created_at' => now()->subDay()])->save();
        $undated = $this->notify($post);
        $undated->forceFill(['created_at' => null])->save();
        $first = $this->notify($post);
        $second = $this->notify($post);
        $foreign = app(NotificationCreator::class)->notify($this->sender->actor, Notification::TYPE_LIKE, $this->recipient->actor, $post);
        $ids = [$first->id, $second->id];
        rsort($ids, SORT_STRING);
        $push = PushNotification::create(['notification_id' => $first->id]);

        $url = self::URL.'?limit=1';
        $page = $this->getJson($url)->assertOk()->assertJsonCount(1)->assertHeader('Vary', 'Authorization, Accept-Language')
            ->assertJsonPath('0.notificationId', $ids[0])->assertJsonPath('0.notificationType', 'like')
            ->assertJsonPath('0.notificationRead', false)->assertJsonPath('0.notificationActor.personId', $this->sender->actor->id)
            ->assertJsonPath('0.notificationTarget', ['postId' => $post->id]);
        $next = $page->headers->get('Link');
        $this->assertSame('<'.url($url.'&after='.$ids[0]).'>; rel="next"', $next);
        $this->getJson($url, ['If-None-Match' => $page->headers->get('ETag')])->assertNotModified();
        $this->getJson($url.'&after='.$ids[0])->assertOk()->assertJsonPath('0.notificationId', $ids[1]);
        $this->getJson($url.'&after='.$ids[1])->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.notificationId', $older->id);
        $this->getJson($url.'&after='.$older->id)->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.notificationId', $undated->id)->assertJsonPath('0.notificationCreatedAt', null)
            ->assertHeaderMissing('Link');
        $this->getJson(self::URL.'?after='.$foreign->id)->assertUnprocessable()->assertJsonValidationErrors('after');
        $this->getJson(self::URL.'?page=2')->assertUnprocessable()->assertJsonValidationErrors('page');
        $this->getJson(self::URL.'?limit=101')->assertUnprocessable()->assertJsonValidationErrors('limit');
        $this->assertFalse($first->fresh()->isRead());
        $this->assertFalse($second->fresh()->isRead());
        $this->assertModelExists($push);
    }

    public function test_destinations_follow_current_content_visibility_and_the_web_profile_target(): void
    {
        $post = $this->postBySender();
        $comment = Comment::create(['post_id' => $post->id, 'actor_id' => $this->sender->actor->id,
            'body' => 'A reply', 'status' => Comment::STATUS_PUBLISHED]);
        $reply = $this->notify($comment, Notification::TYPE_COMMENT);
        $direct = $this->notify($this->postBySender(Post::VISIBILITY_DIRECT), Notification::TYPE_DIRECT_MESSAGE);
        $followed = $this->createFullAccount('followed');
        $follow = Follow::create(['follower_id' => $this->recipient->actor->id, 'following_id' => $followed->actor->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(), 'accepted_at' => now()]);
        $accepted = app(NotificationCreator::class)->notify($this->recipient->actor, Notification::TYPE_FOLLOW_ACCEPTED, $followed->actor, $follow);
        $this->recipient->settings()->update(['locale' => 'it']);

        $response = $this->getJson(self::URL)->assertOk();
        $items = collect($response->json())->keyBy('notificationId');
        $this->assertSame(['postId' => $post->id, 'commentId' => $comment->id], $items[$reply->id]['notificationTarget']);
        $this->assertSame($reply->message('it'), $items[$reply->id]['notificationMessage']);
        $this->assertArrayNotHasKey('notificationTarget', $items[$direct->id]);
        $this->assertSame(['personId' => $followed->actor->id], $items[$accepted->id]['notificationTarget']);

        $post->update(['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $updated = $this->getJson(self::URL, ['If-None-Match' => $response->headers->get('ETag')])->assertOk();
        $this->assertArrayNotHasKey('notificationTarget', collect($updated->json())->keyBy('notificationId')[$reply->id]);
        Http::assertNothingSent();
    }

    public function test_private_notifications_separate_the_message_sender_and_visible_share(): void
    {
        $post = $this->postBySender();
        $person = $this->createFullAccount('carol')->actor;
        $event = Event::create(['actor_id' => $this->sender->actor->id, 'uri' => 'https://openbook.test/events/1',
            'name' => 'Exhibition', 'status' => 'scheduled', 'visibility' => 'public', 'start_at' => now()->addDay()]);
        $tag = Hashtag::create(['name' => 'photography']);
        $composer = app(MessageComposer::class);
        $sender = $this->sender->actor;
        $recipient = $this->recipient->actor;
        $text = $composer->send($sender, $recipient, 'Private text');
        $shares = [];
        foreach ([
            'quoted_post_id' => [$post->id, ['shareType' => 'post', 'postId' => $post->id]],
            'quoted_actor_id' => [$person->id, ['shareType' => 'person', 'personId' => $person->id]],
            'quoted_event_id' => [$event->id, ['shareType' => 'event', 'eventId' => $event->id]],
            'quoted_hashtag_id' => [$tag->id, ['shareType' => 'hashtag', 'hashtagName' => $tag->name]],
        ] as $field => [$id, $share]) {
            $message = $composer->send($sender, $recipient, '', shareIds: [$field => $id]);
            $shares[$message->id] = $share;
        }

        $page = $this->getJson(self::URL)->assertOk()->assertJsonCount(5)->assertDontSee('Private text');
        $items = collect($page->json())->keyBy('notificationTarget.messageId');
        $this->assertSame('directMessage', $items[$text->id]['notificationType']);
        $this->assertSame(['conversationId' => $text->conversation_id, 'messageId' => $text->id], $items[$text->id]['notificationTarget']);
        $this->assertArrayNotHasKey('notificationShare', $items[$text->id]);
        foreach ($shares as $messageId => $share) {
            $item = $items[$messageId];
            $this->assertSame('contentShared', $item['notificationType']);
            $this->assertSame($sender->id, $item['notificationActor']['personId']);
            $this->assertSame(['conversationId' => $text->conversation_id, 'messageId' => $messageId], $item['notificationTarget']);
            $this->assertSame($share, $item['notificationShare']);
        }

        $post->update(['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $person->update(['status' => Actor::STATUS_DELETED]);
        $event->update(['visibility' => Event::VISIBILITY_DIRECT]);
        $tag->delete();
        $updated = $this->getJson(self::URL, ['If-None-Match' => $page->headers->get('ETag')])->assertOk()
            ->assertJsonCount(5)->assertDontSee('notificationShare')->assertDontSee($post->id)
            ->assertDontSee($person->id)->assertDontSee($event->id)->assertDontSee('photography');
        foreach ($updated->json() as $item) {
            $this->assertSame($text->conversation_id, $item['notificationTarget']['conversationId']);
        }
        $this->patchJson(self::URL.'/'.$items[array_key_first($shares)]['notificationId'], ['notificationRead' => true])->assertNoContent();
        $this->assertDatabaseCount('conversation_reads', 0);
        $this->getJson(self::URL.'/unread-count')->assertJsonPath('notificationUnreadCount', 4);
        Http::assertNothingSent();
    }

    public function test_a_page_of_shares_loads_messages_and_hashtags_in_batches(): void
    {
        foreach (['first', 'second', 'third'] as $name) {
            $tag = Hashtag::create(['name' => $name]);
            app(MessageComposer::class)->send($this->sender->actor, $this->recipient->actor, '', shareIds: ['quoted_hashtag_id' => $tag->id]);
        }

        DB::enableQueryLog();
        try {
            $page = $this->getJson(self::URL)->assertOk()->assertJsonCount(3);
            $sql = array_column(DB::getQueryLog(), 'query');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertEqualsCanonicalizing(['first', 'second', 'third'], $page->json('*.notificationShare.hashtagName'));
        foreach (['posts', 'hashtags'] as $table) {
            $this->assertCount(1, array_filter($sql, fn ($query) => str_contains($query, 'from '.DB::getQueryGrammar()->wrapTable($table))));
        }
    }

    public function test_a_deleted_message_loses_both_targets_even_with_a_cached_page(): void
    {
        $message = app(MessageComposer::class)->send($this->sender->actor, $this->recipient->actor, '',
            shareIds: ['quoted_post_id' => $this->postBySender()->id]);
        $etag = $this->getJson(self::URL)->assertOk()->assertJsonPath('0.notificationShare.shareType', 'post')
            ->headers->get('ETag');

        $message->update(['status' => Post::STATUS_DELETED]);
        $this->getJson(self::URL, ['If-None-Match' => $etag])->assertOk()->assertJsonCount(1)
            ->assertJsonMissingPath('0.notificationTarget')->assertJsonMissingPath('0.notificationShare');
    }

    public function test_a_notification_cannot_grant_access_to_another_conversation(): void
    {
        $other = $this->createFullAccount('other')->actor;
        $message = app(MessageComposer::class)->send($this->sender->actor, $other, 'Private', shareIds: ['quoted_post_id' => $this->postBySender()->id]);
        $this->notify($message, Notification::TYPE_CONTENT_SHARED);
        $this->notify($message, Notification::TYPE_LIKE);
        $this->getJson(self::URL)->assertOk()->assertJsonCount(2)
            ->assertDontSee('notificationTarget')->assertDontSee('notificationShare')
            ->assertDontSee($message->id)->assertDontSee($message->conversation_id);
    }

    public function test_community_notifications_load_their_groups_together(): void
    {
        $group = Actor::create([
            'type' => Actor::TYPE_GROUP, 'is_local' => false, 'status' => Actor::STATUS_ACTIVE,
            'preferred_username' => 'garden', 'domain' => 'example.test', 'uri' => 'https://example.test/c/garden',
            'name' => 'The Garden',
        ]);
        foreach ([$this->postBySender(), $this->postBySender()] as $post) {
            $post->announces()->create(['actor_id' => $group->id]);
            $this->notify($post, Notification::TYPE_COMMUNITY_POST);
        }

        DB::enableQueryLog();
        try {
            $items = $this->getJson(self::URL)->assertOk()->assertJsonCount(2)->json();
            $announceQueries = array_filter(DB::getQueryLog(), fn (array $entry) => str_contains($entry['query'], 'from "announces"'));
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }

        $this->assertCount(1, $announceQueries);
        foreach ($items as $item) {
            $this->assertStringContainsString('The Garden', $item['notificationMessage']);
        }
    }

    public function test_single_and_bulk_patches_are_recipient_scoped_and_update_the_web_badge(): void
    {
        $post = $this->postBySender();
        $first = $this->notify($post);
        $second = $this->notify($post);
        $foreign = app(NotificationCreator::class)->notify($this->sender->actor, Notification::TYPE_LIKE, $this->recipient->actor, $post);
        $badge = self::URL.'/unread-count';
        $read = ['notificationRead' => true];
        $revision = $this->recipient->fresh()->notifications_revision;
        $etag = $this->getJson($badge)->assertOk()->assertJsonPath('notificationUnreadCount', 2)->headers->get('ETag');
        $this->getJson($badge, ['If-None-Match' => $etag])->assertNotModified();
        $this->withoutHeader('Authorization')->getJson($badge, ['If-None-Match' => $etag])->assertUnauthorized();
        $this->withToken('test-token');
        $this->patchJson(self::URL.'/'.$foreign->id, $read)->assertNotFound();
        $this->patchJson(self::URL.'/'.Str::uuid(), $read)->assertNotFound();
        $this->patchJson(self::URL.'/'.$first->id, ['notificationRead' => false])->assertUnprocessable();
        $this->patchJson(self::URL, ['notificationRead' => 'true'])->assertUnprocessable();
        $this->assertSame($revision, $this->recipient->fresh()->notifications_revision);

        $response = $this->patchJson(self::URL.'/'.$first->id, $read)->assertNoContent();
        $this->assertTrue($response->headers->hasCacheControlDirective('no-store'));
        $this->patchJson(self::URL.'/'.$first->id, $read)->assertNoContent();
        $this->assertTrue($first->fresh()->isRead());
        $this->assertFalse($second->fresh()->isRead());
        $this->assertSame($revision + 1, $this->recipient->fresh()->notifications_revision);
        $this->getJson($badge, ['If-None-Match' => $etag])->assertOk()->assertJsonPath('notificationUnreadCount', 1);
        $this->actingAs($this->recipient, 'web')->getJson(route('notifications.feed'))->assertOk()->assertJsonPath('unread_count', 1);

        $this->patchJson(self::URL, $read)->assertNoContent();
        $this->patchJson(self::URL, $read)->assertNoContent();
        $this->getJson($badge)->assertOk()->assertJsonPath('notificationUnreadCount', 0);
        $this->assertSame($revision + 2, $this->recipient->fresh()->notifications_revision);
        $this->assertFalse($foreign->fresh()->isRead());
    }

    private function notify(Model $target, string $type = Notification::TYPE_LIKE): Notification
    {
        return app(NotificationCreator::class)->notify($this->recipient->actor, $type, $this->sender->actor, $target);
    }

    private function postBySender(string $visibility = Post::VISIBILITY_PUBLIC): Post
    {
        return Post::create(['actor_id' => $this->sender->actor->id, 'body' => 'A post', 'visibility' => $visibility,
            'status' => Post::STATUS_PUBLISHED, 'published_at' => now()]);
    }
}

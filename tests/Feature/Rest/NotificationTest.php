<?php

namespace Tests\Feature\Rest;

use App\Application\Services\NotificationCreator;
use App\Domain\Accounts\User;
use App\Domain\Comments\Comment;
use App\Domain\Notifications\Notification;
use App\Domain\Notifications\PushNotification;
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
        $this->withToken('test-token');
        Http::preventStrayRequests();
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
        $page = $this->getJson($url)->assertOk()->assertJsonCount(1)->assertHeader('Vary', 'Authorization')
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

<?php

namespace Tests\Feature;

use App\Application\Services\CommentComposer;
use App\Application\Services\CommunityRegistrar;
use App\Application\Services\DomainBlockManager;
use App\Application\Services\FollowManager;
use App\Application\Services\LocalAccountDeletion;
use App\Application\Services\MessageComposer;
use App\Application\Services\PostComposer;
use App\Application\Services\ReactionManager;
use App\Domain\Events\Event;
use App\Domain\Messaging\Conversation;
use App\Domain\Posts\PendingPostPublication;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\RemoteActorDeletionService;
use App\Federation\Delivery\ActorDeletionDelivery;
use App\Infrastructure\Media\Media;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class AccountDeletionTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private const CONFIRM = ['password' => 'Password123', 'confirm' => '1'];

    public function test_deletion_requires_password_and_confirmation_and_only_targets_the_viewer(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');
        $url = route('settings.account.destroy');
        $this->actingAs($alice)->get(route('settings.edit', ['tab' => 'account']))->assertOk()->assertSee(route('settings.account.delete'));
        $this->get(route('settings.account.delete'))->assertOk()->assertSee('@alice')->assertSee($url);
        $this->delete($url, ['password' => 'wrong'])->assertSessionHasErrors(['password', 'confirm']);
        $this->assertModelExists($alice);
        $this->assertFalse(app(RemoteActorDeletionService::class)->delete($alice->actor));
        $this->delete($url, self::CONFIRM + ['user' => $bob->id])->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertModelMissing($alice);
        $this->assertModelExists($bob);
        $this->assertDatabaseMissing('profiles', ['user_id' => $alice->id]);
        $this->assertDatabaseMissing('user_settings', ['user_id' => $alice->id]);
        $this->assertDatabaseMissing('actor_keys', ['actor_id' => $alice->actor->id]);
        $this->assertDatabaseMissing('actor_endpoints', ['actor_id' => $alice->actor->id]);
        $actor = $alice->actor->fresh();
        $this->assertTrue($actor->isDeleted());
        $this->assertNull($actor->user_id);
        $this->assertStringNotContainsString('alice', $actor->uri);
        $this->assertNull($actor->name);
        $this->assertNull($actor->links);
        $this->expectException(ValidationException::class);
        $this->createFullAccount('alice');
    }

    public function test_only_admin_can_delete_another_non_admin_and_never_through_self_route(): void
    {
        $admin = $this->createFullAccount('admin', ['is_admin' => true]);
        $mod = $this->createFullAccount('moderator', ['is_moderator' => true]);
        $user = $this->createFullAccount('user');
        $url = route('admin.users.destroy', $user);
        Follow::create([
            'follower_id' => $this->createRemoteActor('follower')->id, 'following_id' => $user->actor->id,
            'status' => 'accepted', 'requested_at' => now(), 'accepted_at' => now(),
        ]);
        $this->actingAs($mod)->delete($url, self::CONFIRM)->assertForbidden();
        $this->actingAs($admin)->get(route('admin.users.index'))->assertOk()->assertSee(route('admin.users.delete', $user));
        $this->get(route('admin.users.delete', $user))->assertOk()->assertSee('@user');
        $this->delete(route('admin.users.destroy', $admin), self::CONFIRM)->assertForbidden();
        $this->delete($url, ['password' => 'wrong', 'confirm' => 1])->assertSessionHasErrors('password');
        $this->delete($url, self::CONFIRM)->assertRedirect(route('admin.users.index'));
        $this->assertAuthenticatedAs($admin);
        $this->assertDatabaseHas('actor_deletion_deliveries', ['actor_id' => $user->actor->id]);
        $this->assertModelMissing($user);
        $this->assertDatabaseHas('audit_logs', ['action' => 'user.delete', 'subject_id' => $user->id, 'actor_id' => $admin->id]);
    }

    public function test_last_active_admin_is_protected_and_communities_survive(): void
    {
        $admin = $this->createFullAccount('first', ['is_admin' => true]);
        $community = app(CommunityRegistrar::class)->register($admin, ['slug' => 'birds', 'name' => 'Birds']);
        $this->actingAs($admin)->delete(route('settings.account.destroy'), self::CONFIRM)->assertSessionHasErrors('account');
        $this->assertModelExists($admin);
        $other = $this->createFullAccount('second', ['is_admin' => true]);
        $this->delete(route('settings.account.destroy'), self::CONFIRM)->assertRedirect(route('home'));
        $this->assertSame($other->id, $community->fresh()->owner_user_id);
        $this->assertSame(1, $community->fresh()->members_count);
        $this->assertDatabaseHas('follows', ['follower_id' => $other->actor->id, 'following_id' => $community->actor_id, 'status' => 'accepted']);
    }

    public function test_web_deletion_only_signs_the_registered_delete_until_the_last_inbox_finishes(): void
    {
        Http::fakeSequence()->pushStatus(503)->pushStatus(202)->pushStatus(202);
        $user = $this->createFullAccount('departing');
        $actor = $user->actor;
        $uri = $actor->activityPubId();
        foreach (['one.example', 'one.example', 'two.example'] as $i => $domain) {
            $remote = $this->createRemoteActor("peer$i", $domain);
            Follow::create([
                'follower_id' => $i === 2 ? $actor->id : $remote->id,
                'following_id' => $i === 2 ? $remote->id : $actor->id,
                'status' => 'accepted', 'requested_at' => now(), 'accepted_at' => now(),
            ]);
        }

        $this->actingAs($user)->delete(route('settings.account.destroy'), self::CONFIRM)->assertRedirect(route('home'));
        $this->assertGuest();
        $this->assertModelMissing($user);
        $this->assertSame('pending_delete', $actor->refresh()->status);
        $this->assertTrue($actor->isDeleted());
        $this->assertDatabaseCount('actor_deletion_deliveries', 2);
        $jobs = DB::table('jobs')->where('queue', 'delivery')->pluck('payload')
            ->map(fn ($payload) => unserialize(json_decode($payload, true)['data']['command']));
        $this->assertCount(2, $jobs);
        [$first, $second] = $jobs->all();
        $this->assertSame($first->activity, $second->activity);
        $this->assertSame('Delete', $first->activity['type']);
        $this->assertSame($uri, $first->activity['actor']);
        $this->assertSame($uri, $first->activity['object']);
        $this->assertSame(['https://www.w3.org/ns/activitystreams#Public'], $first->activity['to']);
        foreach ([['type' => 'Create'], $first->activity] as $activity) {
            app()->call([new DeliverActivityJob('https://unrelated.example/inbox', $activity, $actor->id), 'handle']);
        }
        Http::assertNothingSent();
        try {
            app()->call([$first, 'handle']);
            $this->fail('Expected retry');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('503', $error->getMessage());
        }
        $this->assertDatabaseCount('actor_deletion_deliveries', 2);
        app()->call([$first, 'handle']);
        app()->call([$first, 'handle']);
        Http::assertSentCount(2);
        Http::assertSent(fn ($request) => str_contains($request->header('Signature')[0], $uri.'#main-key'));
        ActorDeletionDelivery::finalize();
        $this->assertNotNull($actor->fresh()->key);
        $second->failed(new \RuntimeException('Exhausted'));
        ActorDeletionDelivery::finalize();
        $this->assertSame('deleted', $actor->refresh()->status);
        $this->assertNull($actor->key);
        $this->assertDatabaseCount('actor_deletion_deliveries', 0);
        app()->call([$second, 'handle']);
        Http::assertSentCount(2);
    }

    public function test_delete_jobs_roll_back_with_the_account_and_expire_even_if_the_queue_stalls(): void
    {
        Http::fake();
        $user = $this->createFullAccount('rollback');
        $actor = $user->actor;
        $peer = $this->createRemoteActor('peer');
        $ids = [$actor->id, $peer->id];
        sort($ids);
        Conversation::create(['participant_low_id' => $ids[0], 'participant_high_id' => $ids[1]]);
        DB::beginTransaction();
        app(LocalAccountDeletion::class)->delete($user, $user);
        $this->assertDatabaseCount('actor_deletion_deliveries', 1);
        DB::rollBack();
        $this->assertModelExists($user);
        $this->assertDatabaseCount('actor_deletion_deliveries', 0);
        $this->assertDatabaseMissing('jobs', ['queue' => 'delivery']);
        app(LocalAccountDeletion::class)->delete($user, $user);
        $this->travel(7)->days();
        $this->artisan('openbook:deliver')->assertSuccessful();
        Http::assertNothingSent();
        $this->assertSame('deleted', $actor->fresh()->status);
        $this->assertNull($actor->fresh()->key);
    }

    public function test_cron_delivers_and_finalizes_while_respecting_new_domain_blocks(): void
    {
        Http::fake(['https://allowed.example/inbox' => Http::response('', 202)]);
        $admin = $this->createFullAccount('operator', ['is_admin' => true]);
        $user = $this->createFullAccount('leaving');
        $actor = $user->actor;
        $blocks = app(DomainBlockManager::class);
        $blocks->block($admin, 'before.example');
        foreach (['before.example', 'after.example', 'allowed.example'] as $i => $domain) {
            Follow::create([
                'follower_id' => $this->createRemoteActor("peer$i", $domain)->id,
                'following_id' => $actor->id, 'status' => 'accepted', 'requested_at' => now(), 'accepted_at' => now(),
            ]);
        }
        app(LocalAccountDeletion::class)->delete($user, $user);
        $this->assertDatabaseCount('actor_deletion_deliveries', 2);
        $blocks->block($admin, 'after.example');
        $this->artisan('openbook:deliver')->assertSuccessful();
        Http::assertSentCount(1);
        Http::assertSent(fn ($request) => $request->url() === 'https://allowed.example/inbox');
        $this->assertSame('deleted', $actor->fresh()->status);
        $this->assertNull($actor->fresh()->key);
        $this->assertDatabaseCount('actor_deletion_deliveries', 0);
        $this->assertDatabaseCount('failed_jobs', 0);
    }

    public function test_content_is_scrubbed_but_other_peoples_replies_are_preserved(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');
        app(FollowManager::class)->follow($alice->actor, $bob->actor);
        $post = app(PostComposer::class)->compose($alice->actor, ['body' => 'Sensitive #test', 'content_warning' => 'Spoiler']);
        $parent = app(CommentComposer::class)->compose($alice->actor, $post, 'Private text');
        $reply = app(CommentComposer::class)->compose($bob->actor, $post, 'My reply', $parent);
        app(LocalAccountDeletion::class)->delete($alice, $alice);
        $this->assertDatabaseHas('posts', ['id' => $post->id, 'body' => '', 'content_warning' => null, 'status' => 'deleted']);
        $this->assertDatabaseHas('comments', ['id' => $parent->id, 'body' => '', 'status' => 'deleted']);
        $this->assertSame('My reply', $reply->fresh()->body);
        $this->assertDatabaseMissing('post_hashtags', ['post_id' => $post->id]);
        $this->assertDatabaseMissing('follows', ['follower_id' => $alice->actor->id]);
    }

    public function test_surviving_posts_and_private_threads_do_not_expose_the_deleted_account(): void
    {
        Queue::fake();
        $alice = $this->createFullAccount('formercontact');
        $bob = $this->createFullAccount('reader');
        $post = app(PostComposer::class)->compose($bob->actor, ['body' => 'My post']);
        app(ReactionManager::class)->like($alice->actor, $post);
        foreach (['One', 'Two'] as $text) {
            app(CommentComposer::class)->compose($alice->actor, $post, $text);
        }
        $this->assertSame(2, $post->fresh()->comments_count);
        $message = app(MessageComposer::class)->send($bob->actor, $alice->actor, 'Keep this');
        app(MessageComposer::class)->send($alice->actor, $bob->actor, 'Remove this');
        app(LocalAccountDeletion::class)->delete($alice, $alice);
        $this->assertSame(0, $post->fresh()->comments_count);
        $this->assertSame(0, $post->fresh()->likes_count);
        $this->actingAs($bob)->get(route('messages.show', $message->conversation_id))->assertOk()
            ->assertSee(__('openbook.messages.deleted_user'))->assertSee('Keep this')
            ->assertDontSee('Remove this')->assertDontSee('formercontact')->assertDontSee('deleted.invalid');
    }

    public function test_event_mentions_and_reactions_do_not_survive_their_content(): void
    {
        $alice = $this->createFullAccount('organizer');
        $bob = $this->createFullAccount('guest');
        foreach ([$alice, $bob] as $owner) {
            $event = Event::create([
                'actor_id' => $owner->actor->id, 'uri' => url('/events/'.$owner->id),
                'name' => 'Meetup', 'visibility' => 'public', 'status' => 'scheduled', 'start_at' => now()->addDay(),
            ]);
            $event->mentions()->create(['actor_id' => $bob->actor->id]);
            $comment = $event->comments()->create([
                'actor_id' => $owner === $alice ? $bob->actor->id : $alice->actor->id,
                'body' => 'Comment', 'status' => 'published',
            ]);
            $comment->mentions()->create(['actor_id' => $bob->actor->id]);
            if ($owner === $alice) {
                $comment->likes()->create(['actor_id' => $bob->actor->id]);
            }
        }
        app(LocalAccountDeletion::class)->delete($alice, $alice);
        $this->assertDatabaseCount('likes', 0);
        $this->assertDatabaseCount('mentions', 1);
        $this->assertTrue($event->mentions()->exists());
        $this->assertSame('deleted', $comment->fresh()->status);
    }

    public function test_changed_credentials_invalidate_a_deletion_in_progress(): void
    {
        $user = $this->createFullAccount('changed');
        $user->fresh()->update(['email' => 'changed-again@example.test']);
        try {
            app(LocalAccountDeletion::class)->delete($user, $user);
            $this->fail('Stale confirmation accepted');
        } catch (HttpException $error) {
            $this->assertSame(403, $error->getStatusCode());
        }
        $this->assertModelExists($user);
    }

    public function test_staging_cleanup_failure_does_not_turn_committed_deletion_into_an_error(): void
    {
        $user = $this->createFullAccount('cleanup');
        $queued = PendingPostPublication::create([
            'actor_id' => $user->actor->id, 'payload' => [], 'status' => PendingPostPublication::STATUS_PENDING,
        ]);
        Storage::shouldReceive('disk')->with('local')->once()->andThrow(new \RuntimeException('Storage offline'));
        Log::spy();
        app(LocalAccountDeletion::class)->delete($user, $user);
        $this->assertModelMissing($user);
        Log::shouldHaveReceived('warning')->with('Staged publication cleanup failed.', ['publication_id' => $queued->id]);
    }

    public function test_files_are_removed_only_after_commit(): void
    {
        $disk = Storage::fake('public');
        $user = $this->createFullAccount('photos');
        $user->profile->update(['avatar_path' => 'photo.jpg']);
        $media = Media::create(['actor_id' => $user->actor->id, 'disk' => 'public', 'path' => 'original.jpg', 'mime_type' => 'image/jpeg', 'byte_size' => 1]);
        $media->variants()->create(['type' => 'thumbnail', 'disk' => 'public', 'path' => 'small.jpg', 'width' => 1, 'height' => 1]);
        $queue = PendingPostPublication::create([
            'actor_id' => $user->actor->id, 'payload' => ['body' => 'Draft'], 'status' => PendingPostPublication::STATUS_PENDING,
        ]);
        $local = Storage::fake('local');
        $staged = 'post-publication/'.$queue->id.'/pending.mp4';
        $local->put($staged, 'video');
        $paths = ['photo.jpg', 'original.jpg', 'small.jpg'];
        foreach ($paths as $path) {
            $disk->put($path, 'x');
        }
        DB::beginTransaction();
        app(LocalAccountDeletion::class)->delete($user, $user);
        DB::rollBack();
        $disk->assertExists($paths);
        $local->assertExists($staged);
        $this->assertModelExists($user);
        app(LocalAccountDeletion::class)->delete($user, $user);
        $disk->assertMissing($paths);
        $local->assertMissing($staged);
        $this->assertModelMissing($queue);
        $this->assertModelMissing($media);
    }
}

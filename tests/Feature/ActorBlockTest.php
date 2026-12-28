<?php

namespace Tests\Feature;

use App\Application\Queries\FeedQuery;
use App\Application\Queries\FeedWelcomeQuery;
use App\Application\Queries\PopularRemoteActorsQuery;
use App\Application\Queries\SuggestedActorsByBioQuery;
use App\Application\Queries\SuggestedLocalActorsQuery;
use App\Application\Services\ActorBlockManager;
use App\Application\Services\ActorBlocks;
use App\Application\Services\AnnounceManager;
use App\Application\Services\CommentComposer;
use App\Application\Services\DirectMessagePolicy;
use App\Application\Services\FollowManager;
use App\Application\Services\NotificationInbox;
use App\Application\Services\PostComposer;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Inbox\InboxActivityProcessor;
use App\Federation\Inbox\InboxItem;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Laravel\Passport\Passport;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\ReceivesSignedActivities;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class ActorBlockTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, ReceivesSignedActivities, RefreshDatabase, UsesPassportKeys;

    public function test_a_stale_profile_cannot_be_followed_after_deletion_starts(): void
    {
        $viewer = $this->createFullAccount('alice')->actor;
        $target = $this->createFullAccount('bob')->actor;
        Actor::whereKey($target->id)->update(['status' => Actor::STATUS_PENDING_DELETE]);

        $this->expectException(\InvalidArgumentException::class);
        app(FollowManager::class)->follow($viewer, $target);
    }

    public function test_a_deleted_profile_can_be_unblocked_but_not_blocked_again_from_a_stale_profile(): void
    {
        $viewer = $this->createFullAccount('alice')->actor;
        $target = $this->createFullAccount('bob')->actor;
        $manager = app(ActorBlockManager::class);
        $manager->set($viewer, $target, true);
        Actor::whereKey($target->id)->update(['status' => Actor::STATUS_DELETED]);

        $manager->set($viewer, $target, false);
        $this->assertDatabaseCount('actor_blocks', 0);
        $this->expectException(NotFoundHttpException::class);
        $manager->set($viewer, $target, true);
    }

    public function test_both_directions_are_independent_and_unblocking_never_restores_follows(): void
    {
        $alice = $this->createFullAccount('alice');
        $bob = $this->createFullAccount('bob');
        $bob->actor->update(['manually_approves_followers' => true]);
        $follows = app(FollowManager::class);
        $follows->follow($bob->actor, $alice->actor);
        $follows->follow($alice->actor, $bob->actor);
        $this->assertDatabaseCount('follows', 2);
        $this->assertGreaterThan(0, app(NotificationInbox::class)->unreadCount($alice));
        $url = route('actors.block', $bob->actor);
        $this->actingAs($alice)->get(route('profile.show', 'bob'))->assertOk()->assertSee($url);
        $this->put($url)->assertRedirect();
        $this->put($url)->assertRedirect();
        $this->assertDatabaseCount('actor_blocks', 1);
        $this->assertDatabaseCount('follows', 0);
        $this->assertSame(0, app(NotificationInbox::class)->unreadCount($alice));
        $this->get(route('blocks.index'))->assertOk()->assertSee('bob');
        $this->get(route('profile.show', 'bob'))->assertOk()->assertSeeText(__('openbook.blocks.badge'));
        $this->post(route('actors.follow', $bob->actor))->assertForbidden();
        $this->assertFalse(app(DirectMessagePolicy::class)->canSend($bob->actor, $alice->actor));
        $manager = app(ActorBlockManager::class);
        $manager->set($bob->actor, $alice->actor, true);
        $this->delete($url)->assertRedirect();
        $this->assertTrue(ActorBlocks::between($alice->actor, $bob->actor));
        $this->get(route('profile.show', 'bob'))->assertOk()->assertDontSeeText(__('openbook.blocks.badge'));
        $manager->set($bob->actor, $alice->actor, false);
        $this->assertFalse(ActorBlocks::between($alice->actor, $bob->actor));
        $this->assertDatabaseCount('follows', 0);
    }

    public function test_block_filters_third_party_shares_before_the_page_limit_and_hides_comments(): void
    {
        $viewer = $this->createFullAccount('viewer');
        $friend = $this->createFullAccount('friend')->actor;
        $other = $this->createFullAccount('other')->actor;
        app(FollowManager::class)->follow($viewer->actor, $friend);
        $visible = app(PostComposer::class)->compose($friend, ['body' => 'Visible']);
        $parent = app(CommentComposer::class)->compose($other, $visible, 'Hidden reply');
        $reply = app(CommentComposer::class)->compose($friend, $visible, 'Visible reply', $parent);
        $this->travel(2)->seconds();
        $hidden = app(PostComposer::class)->compose($other, ['body' => 'Hidden post']);
        app(AnnounceManager::class)->announce($friend, $hidden);
        $feed = app(FeedQuery::class);
        $this->assertSame($hidden->id, $feed->forActor($viewer->actor, null, 1)->getCollection()->first()->id);
        app(ActorBlockManager::class)->set($other, $viewer->actor, true);
        $this->assertSame($visible->id, $feed->forActor($viewer->actor, null, 1)->getCollection()->sole()->id);
        $this->actingAs($viewer)->get(route('posts.show', $visible))->assertOk()->assertDontSee('Hidden reply')
            ->assertSeeTextInOrder([__('openbook.comments.hidden'), 'Visible reply'])
            ->assertDontSee(route('comments.show', $parent), false);
        $this->get(route('comments.show', $reply))->assertOk()->assertDontSee('Hidden reply')
            ->assertSeeTextInOrder([__('openbook.comments.hidden'), 'Visible reply'])
            ->assertDontSee(route('comments.show', $parent), false);
        $this->get(route('comments.show', $parent))->assertOk()->assertDontSee('Hidden reply')
            ->assertSeeText(__('openbook.comments.hidden_author'))->assertSeeText('Visible reply');
        $this->get(route('posts.show', $hidden))->assertNotFound();
        $this->assertTrue(Post::visibleTo($friend)->whereKey($hidden)->exists());
    }

    public function test_blocking_a_followed_account_does_not_make_it_a_suggestion_again(): void
    {
        $viewer = $this->createFullAccount('viewer');
        $visible = $this->createFullAccount('visible');
        $other = $this->createFullAccount('other');
        $other->forceFill(['is_admin' => true])->save();
        $other->profile->forceFill(['bio' => 'Photography'])->save();
        app(FollowManager::class)->follow($viewer->actor, $other->actor);
        $url = route('actors.block', $other->actor);
        $this->actingAs($viewer)->put($url)->assertRedirect();
        $this->get(route('feed.index'))->assertOk()
            ->assertSee(route('profile.show', 'visible'), false)
            ->assertDontSee(route('profile.show', 'other'), false);
        $welcome = app(FeedWelcomeQuery::class)->forViewer($viewer->actor, $viewer->id);
        $this->assertEmpty($welcome['staff']);
        $this->assertSame([$visible->actor->id], $welcome['local']->pluck('id')->all());
        $this->assertEmpty(app(SuggestedActorsByBioQuery::class)->forViewer($viewer->actor, 'Photography'));
        $this->assertFalse(app(SuggestedLocalActorsQuery::class)->forViewer($other->actor)->contains('id', $viewer->actor->id));
        $this->delete($url)->assertRedirect();
        $this->assertTrue(app(SuggestedLocalActorsQuery::class)->forViewer($viewer->actor)->contains('id', $other->actor->id));
    }

    public function test_remote_suggestions_exclude_both_directions_before_pagination(): void
    {
        Queue::fake();
        $viewer = $this->createFullAccount('viewer')->actor;
        $first = $this->createRemoteActor('first', overrides: ['summary' => 'Photography']);
        $second = $this->createRemoteActor('second', overrides: ['summary' => 'Photography']);
        $visible = $this->createRemoteActor('visible', overrides: ['summary' => 'Photography']);
        foreach ([$first, $second, $visible] as $i => $actor) {
            Post::create(['actor_id' => $actor->id, 'body' => 'Public', 'visibility' => 'public', 'published_at' => now()->subSeconds($i)]);
        }
        $popular = app(PopularRemoteActorsQuery::class);
        $this->assertCount(3, $popular->forViewer($viewer));
        app(ActorBlockManager::class)->set($viewer, $first, true);
        $this->receive($second, ['id' => $second->uri.'#blocks/1', 'actor' => $second->uri, 'type' => 'Block', 'object' => $viewer->uri]);
        $this->assertSame($visible->id, $popular->forViewer($viewer, 1)->sole()->id);
        $page = $popular->paginateForViewer($viewer, 1);
        $this->assertSame($visible->id, $page->getCollection()->sole()->id);
        $this->assertFalse($page->hasMorePages());
        $this->assertSame($visible->id, app(SuggestedActorsByBioQuery::class)->forViewer($viewer, 'Photography')->sole()->id);
    }

    public function test_remote_bot_can_be_blocked_from_the_profile_and_unblocked_via_rest(): void
    {
        Queue::fake();
        $this->configurePassportKeys();
        $viewer = $this->createFullAccount('viewer');
        $bot = $this->createRemoteActor('catbot', overrides: ['type' => Actor::TYPE_APPLICATION]);
        $profile = route('actors.show', $bot);
        $url = route('actors.block', $bot);
        $this->actingAs($viewer)->get($profile)->assertOk()->assertSee($url)->assertSeeText(__('openbook.blocks.block'));
        $this->put($url)->assertRedirect();
        $this->get($profile)->assertOk()
            ->assertSeeText(__('openbook.blocks.unblock'))
            ->assertSeeText(__('openbook.actors.application_badge'))
            ->assertSeeText(__('openbook.blocks.badge'));
        Passport::actingAs($viewer, ['api'], 'rest');
        $this->withToken('test-token');
        $api = '/rest/v1/persons/'.$bot->id.'/block';
        $this->getJson($api)->assertOk()->assertJsonPath('blocking', true);
        $this->deleteJson($api)->assertOk()->assertJsonPath('blocking', false);
        $this->receive($bot, ['id' => $bot->uri.'#blocks/1', 'actor' => $bot->uri, 'type' => 'Block', 'object' => $viewer->actor->uri]);
        $this->getJson($api)->assertOk()->assertJsonPath('blockedBy', true);
    }

    public function test_rest_controls_are_private_and_reject_self_blocking(): void
    {
        $this->configurePassportKeys();
        $viewer = $this->createFullAccount('viewer');
        $other = $this->createFullAccount('other');
        $url = '/rest/v1/persons/'.$other->actor->id.'/block';
        $this->getJson($url)->assertUnauthorized();
        Passport::actingAs($viewer, ['api'], 'rest');
        $this->withToken('test-token');
        $this->putJson('/rest/v1/persons/'.$viewer->actor->id.'/block')->assertStatus(422);
        $this->putJson($url)->assertOk()->assertExactJson(['blocking' => true, 'blockedBy' => false]);
        $this->getJson('/rest/v1/me/blocks')->assertOk()->assertJsonPath('0.personId', $other->actor->id);
        $this->putJson('/rest/v1/persons/'.$other->actor->id.'/follow')->assertForbidden();
        $this->deleteJson($url)->assertOk()->assertJsonPath('blocking', false);
        $this->getJson('/rest/v1/me/blocks')->assertOk()->assertJsonCount(0);
    }

    public function test_blocked_profiles_are_removed_from_message_shares_but_the_text_remains(): void
    {
        $this->configurePassportKeys();
        $viewer = $this->createFullAccount('viewer');
        $friend = $this->createFullAccount('friend');
        $other = $this->createFullAccount('other');
        Passport::actingAs($viewer, ['api'], 'rest');
        $this->withToken('test-token');
        $share = ['shareType' => 'person', 'personId' => $other->actor->id];
        $id = $this->postJson('/rest/v1/persons/'.$friend->actor->id.'/messages', [
            'messageContent' => 'Hello', 'messageShare' => $share,
        ])->assertCreated()->assertJsonPath('messageShare', $share)->json('messageConversationId');
        app(ActorBlockManager::class)->set($viewer->actor, $other->actor, true);
        $this->getJson('/rest/v1/conversations/'.$id.'/messages')->assertOk()
            ->assertJsonPath('0.messageContent', 'Hello')->assertJsonMissingPath('0.messageShare');
    }

    public function test_conversation_history_is_preserved_but_cannot_be_used_to_bypass_a_block(): void
    {
        $this->configurePassportKeys();
        $viewer = $this->createFullAccount('sender');
        $other = $this->createFullAccount('recipient');
        Passport::actingAs($viewer, ['api'], 'rest');
        $this->withToken('test-token');
        $id = $this->postJson('/rest/v1/persons/'.$other->actor->id.'/messages', ['messageContent' => 'Before'])
            ->assertCreated()->json('messageConversationId');
        $url = '/rest/v1/conversations/'.$id;
        app(ActorBlockManager::class)->set($other->actor, $viewer->actor, true);
        $this->getJson($url)->assertOk()->assertJsonPath('conversationCanSend', false);
        $this->getJson($url.'/messages')->assertOk()->assertJsonPath('0.messageContent', 'Before');
        $this->postJson($url.'/messages', ['messageContent' => 'After'])->assertForbidden();
        $this->assertDatabaseCount('posts', 1);
    }

    public function test_quotes_are_hidden_and_the_list_is_scoped_to_its_owner(): void
    {
        $this->configurePassportKeys();
        $viewer = $this->createFullAccount('reader');
        $other = $this->createFullAccount('author')->actor;
        $friend = $this->createFullAccount('friend')->actor;
        $post = app(PostComposer::class)->compose($other, ['body' => 'Original message']);
        $quote = app(PostComposer::class)->compose($friend, ['body' => 'Commentary', 'quoted_post_id' => $post->id]);
        $manager = app(ActorBlockManager::class);
        $manager->set($viewer->actor, $other, true);
        $this->actingAs($viewer)->get(route('posts.show', $quote))->assertOk()->assertSee('Commentary')->assertDontSee('Original message');
        Passport::actingAs($viewer, ['api'], 'rest');
        $this->withToken('test-token');
        $this->getJson('/rest/v1/posts/'.$quote->id)->assertOk()->assertJsonMissingPath('postQuotedPost');
        $manager->set($viewer->actor, $friend, true);
        $manager->set($friend, $other, true);
        $first = $this->getJson('/rest/v1/me/blocks?limit=1')->assertOk()->assertJsonCount(1)->assertHeader('Link');
        $second = $this->getJson('/rest/v1/me/blocks?limit=1&after='.$first->json('0.personId'))->assertOk()->assertJsonCount(1)->assertHeaderMissing('Link');
        $this->assertEqualsCanonicalizing([$other->id, $friend->id], [$first->json('0.personId'), $second->json('0.personId')]);
    }

    public function test_imported_block_filters_world_comments_and_direct_rest_operations(): void
    {
        Queue::fake();
        $this->configurePassportKeys();
        $viewer = $this->createFullAccount('reader');
        $remote = $this->createRemoteActor('writer');
        $post = Post::create(['actor_id' => $remote->id, 'body' => 'Remote', 'visibility' => 'public', 'published_at' => now()]);
        $own = app(PostComposer::class)->compose($viewer->actor, ['body' => 'Thread']);
        $comment = Comment::create(['post_id' => $own->id, 'actor_id' => $remote->id, 'body' => 'Hidden comment text', 'uri' => $remote->uri.'/notes/1']);
        Passport::actingAs($viewer, ['api'], 'rest');
        $this->withToken('test-token');
        $this->getJson('/rest/v1/posts?engine=world')->assertOk()->assertJsonCount(1);
        $this->receive($remote, ['type' => 'Block', 'id' => $remote->uri.'#blocks/1', 'actor' => $remote->uri, 'object' => $viewer->actor->uri]);
        $this->getJson('/rest/v1/persons/'.$remote->id.'/block')->assertExactJson(['blocking' => false, 'blockedBy' => true]);
        $this->getJson('/rest/v1/me/blocks')->assertJsonCount(0);
        $this->getJson('/rest/v1/posts?engine=world')->assertOk()->assertJsonCount(0);
        $this->getJson('/rest/v1/posts/'.$post->id)->assertNotFound();
        $url = '/rest/v1/posts/'.$own->id.'/comments';
        $this->travel(1)->second();
        $reply = Comment::create(['post_id' => $own->id, 'parent_comment_id' => $comment->id,
            'actor_id' => $viewer->actor->id, 'body' => 'Visible reply']);
        foreach (['it' => ['Utente nascosto', 'Commento nascosto'], 'fi' => ['Piilotettu käyttäjä', 'Piilotettu kommentti'], 'en' => ['Hidden user', 'Hidden comment']] as $language => [$name, $body]) {
            $page = $this->getJson($url.'?limit=1', ['Accept-Language' => $language])->assertOk()
                ->assertHeader('Vary', 'Authorization, Accept-Language')->assertJsonPath('0.commentHidden', true)
                ->assertJsonPath('0.commentAuthor.personName', $name)->assertJsonPath('0.commentContent', $body)
                ->assertJsonPath('0.commentAuthor.personUsername', '')->assertJsonPath('0.commentAuthor.personDomain', '')
                ->assertJsonMissingPath('0.commentAttachments')->assertDontSee('Hidden comment text')->assertDontSee($remote->id);
            $this->getJson($url.'/'.$comment->id, ['Accept-Language' => $language])->assertOk()->assertExactJson($page->json('0'));
        }
        $this->getJson($url.'?after='.$comment->id)->assertOk()
            ->assertJsonPath('0.commentId', $reply->id)->assertJsonPath('0.commentParentId', $comment->id);
        $this->postJson($url, ['commentParentId' => $comment->id, 'commentContent' => 'No'])->assertUnprocessable();
        $this->putJson('/rest/v1/posts/'.$post->id.'/like')->assertNotFound();
        $this->putJson('/rest/v1/posts/'.$post->id.'/announce')->assertNotFound();
        $this->postJson('/rest/v1/persons/'.$remote->id.'/messages', ['messageContent' => 'Hello'])->assertForbidden();
        $this->receive($remote, ['type' => 'Follow', 'id' => $remote->uri.'/follow', 'actor' => $remote->uri, 'object' => $viewer->actor->uri]);
        $this->assertDatabaseCount('follows', 0);
    }

    public function test_large_block_lists_still_filter_in_both_directions_before_pagination(): void
    {
        $viewer = $this->createFullAccount('many')->actor;
        $others = [];
        for ($i = 0; $i < 66; $i++) {
            $other = Actor::create(['preferred_username' => 'writer'.$i, 'uri' => 'https://remote.example/'.$i,
                'domain' => 'remote.example', 'type' => Actor::TYPE_PERSON, 'is_local' => false]);
            $others[] = $other;
            if ($i < 65) {
                $source = $i % 2 ? $viewer : $other;
                app(ActorBlockManager::class)->set($source, $i % 2 ? $other : $viewer, true,
                    $i % 2 ? null : $other->uri.'/block');
            }
            Post::create(['actor_id' => $other->id, 'body' => 'World', 'visibility' => 'public', 'published_at' => now()->subSeconds($i)]);
        }
        $page = app(FeedQuery::class)->world(null, 1, [], $viewer);
        $this->assertSame($others[65]->id, $page->getCollection()->sole()->actor_id);
    }

    public function test_federated_block_and_undo_only_go_to_the_personal_inbox(): void
    {
        Queue::fake();
        $local = $this->createFullAccount('local')->actor;
        $remote = $this->createRemoteActor('remote');
        $manager = app(ActorBlockManager::class);
        $manager->set($local, $remote, true);
        $manager->set($local, $remote, true);
        $manager->set($local, $remote, false);
        [$block, $undo] = Queue::pushed(DeliverActivityJob::class)->values();
        Queue::assertPushed(DeliverActivityJob::class, 2);
        $this->assertSame($remote->endpoints->inbox, $block->inboxUrl);
        $this->assertSame('Block', $block->activity['type']);
        $this->assertSame($remote->uri, $block->activity['object']);
        $this->assertSame('Undo', $undo->activity['type']);
        $this->assertSame($block->activity['id'], $undo->activity['object']['id']);
    }

    public function test_remote_actor_may_retract_but_not_add_likes_after_a_block(): void
    {
        Queue::fake();
        $local = $this->createFullAccount('local')->actor;
        $remote = $this->createRemoteActor('remote');
        $post = app(PostComposer::class)->compose($local, ['body' => 'Original']);
        $like = ['id' => $remote->uri.'/likes/1', 'actor' => $remote->uri, 'type' => 'Like', 'object' => url('/posts/'.$post->id)];
        $this->receive($remote, $like);
        $this->assertSame(1, $post->likes()->count());
        app(ActorBlockManager::class)->set($local, $remote, true);
        $this->receive($remote, ['id' => $remote->uri.'/undo', 'actor' => $remote->uri, 'type' => 'Undo', 'object' => $like]);
        $this->assertSame(0, $post->likes()->count());
        $like['id'] = $remote->uri.'/likes/2';
        $this->receive($remote, $like);
        $this->assertSame(0, $post->likes()->count());
    }

    public function test_signed_block_and_undo_through_the_personal_inbox(): void
    {
        Queue::fake();
        $local = $this->createFullAccount('inboxowner')->actor;
        $remote = $this->createRemoteActor('sender');
        $block = ['id' => $remote->uri.'#blocks/7', 'actor' => $remote->uri, 'type' => 'Block', 'object' => $local->uri];
        $this->receiveSigned($block, $remote, '/users/inboxowner/inbox');
        $this->assertTrue(ActorBlocks::between($local, $remote));
        $this->receiveSigned(['actor' => $remote->uri, 'type' => 'Undo', 'object' => $block], $remote, '/users/inboxowner/inbox');
        $this->assertFalse(ActorBlocks::between($local, $remote));
        Queue::assertNotPushed(DeliverActivityJob::class);
    }

    public function test_remote_block_cannot_be_undone_by_another_signer_or_stale_reference(): void
    {
        Queue::fake();
        $local = $this->createFullAccount('local')->actor;
        $remote = $this->createRemoteActor('remote');
        $other = $this->createRemoteActor('other');
        $block = ['id' => $remote->uri.'#blocks/1', 'actor' => $remote->uri, 'type' => 'Block', 'object' => $local->uri];
        $this->receive($other, $block);
        $this->assertDatabaseCount('actor_blocks', 0);
        $this->receive($remote, $block);
        $this->assertTrue(ActorBlocks::between($remote, $local));
        $undo = ['id' => $remote->uri.'/undo', 'actor' => $remote->uri, 'type' => 'Undo', 'object' => $block];
        $this->receive($remote, $undo);
        $this->assertFalse(ActorBlocks::between($remote, $local));
        $block['id'] = $remote->uri.'#blocks/2';
        $this->receive($remote, $block);
        $this->receive($remote, $undo);
        $this->assertTrue(ActorBlocks::between($remote, $local));
        $undo['object'] = $block['id'];
        $this->receive($other, $undo);
        $this->assertTrue(ActorBlocks::between($remote, $local));
        $this->receive($remote, $undo);
        $this->assertFalse(ActorBlocks::between($remote, $local));
        Queue::assertNotPushed(DeliverActivityJob::class);
    }

    private function receive(Actor $signer, array $activity): void
    {
        $item = new InboxItem(['actor_uri' => $signer->uri, 'activity_type' => $activity['type'], 'payload' => json_encode($activity)]);
        app(InboxActivityProcessor::class)->process($item);
    }
}

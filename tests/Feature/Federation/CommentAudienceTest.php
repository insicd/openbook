<?php

namespace Tests\Feature\Federation;

use App\Application\Services\CommentComposer;
use App\Application\Services\CommunityRegistrar;
use App\Application\Services\LocalContentDeleter;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Inbox\RemoteNoteUpserter;
use App\Federation\Serialization\NoteSerializer;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class CommentAudienceTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    public function test_nested_reply_json_and_deliveries_include_root_parent_mentions_and_followers(): void
    {
        Queue::fake();
        Http::preventStrayRequests();
        $mario = $this->createFullAccount('mario');
        $root = $this->createRemoteActor('threadowner', 'root.example');
        $anna = $this->createRemoteActor('anna', 'anna.example');
        $mentioned = $this->createRemoteActor('mentioned', 'mentioned.example');
        $follower = $this->createRemoteActor('follower', 'anna.example');
        Follow::create([
            'following_id' => $mario->actor->id, 'follower_id' => $follower->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(),
        ]);
        $post = Post::create(['actor_id' => $root->id, 'uri' => $root->uri.'/posts/1', 'body' => 'Thread', 'published_at' => now()]);
        $parent = Comment::create(['post_id' => $post->id, 'actor_id' => $anna->id, 'uri' => $anna->uri.'/comments/1', 'body' => 'Anna']);
        $composer = app(CommentComposer::class);
        $comment = $composer->compose($mario->actor, $post, 'Hello @mentioned@mentioned.example', $parent);
        $note = NoteSerializer::forComment($comment);

        foreach ([$root, $anna, $mentioned] as $recipient) {
            $this->assertContains($recipient->uri, $note['cc']);
            Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->inboxUrl === $recipient->deliveryInboxUrl()
                && $job->activity['cc'] === $note['cc']
                && $job->activity['object']['cc'] === $note['cc']);
        }
        Queue::assertPushed(DeliverActivityJob::class, 3);
        $this->assertSame($parent->uri, $note['inReplyTo']);
        $this->assertStringNotContainsString('@threadowner', $note['content']);

        Queue::fake();
        $composer->update($mario->actor, $comment, 'Mention removed');
        Queue::assertPushed(DeliverActivityJob::class, 3);
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['type'] === 'Update'
            && $job->inboxUrl === $mentioned->deliveryInboxUrl()
            && in_array($mentioned->uri, $job->activity['cc'], true)
            && ! collect($job->activity['object']['tag'])->contains('href', $mentioned->uri));

        Queue::fake();
        app(LocalContentDeleter::class)->delete($mario->actor, $comment);
        foreach ([$root, $anna] as $recipient) {
            Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->activity['type'] === 'Delete'
                && $job->inboxUrl === $recipient->deliveryInboxUrl()
                && in_array($recipient->uri, $job->activity['cc'], true));
        }
    }

    public function test_private_community_mentions_do_not_deliver_outside_the_group(): void
    {
        Queue::fake();
        $owner = $this->createFullAccount('privateowner');
        $community = app(CommunityRegistrar::class)->register($owner, ['slug' => 'private-audience', 'name' => 'Private', 'is_private' => true]);
        $member = $this->createRemoteActor('member', 'members.example');
        $outsider = $this->createRemoteActor('outsider', 'outsiders.example');
        Follow::create(['following_id' => $community->actor_id, 'follower_id' => $member->id, 'status' => 'accepted', 'requested_at' => now()]);
        Follow::create(['following_id' => $owner->actor->id, 'follower_id' => $outsider->id, 'status' => 'accepted', 'requested_at' => now()]);
        $post = Post::create(['actor_id' => $owner->actor->id, 'community_id' => $community->id, 'body' => 'Private', 'published_at' => now()]);
        $comment = app(CommentComposer::class)->compose($owner->actor, $post, 'Hello @outsider@outsiders.example');
        $note = NoteSerializer::forComment($comment);
        $this->assertNotContains($outsider->uri, array_merge($note['to'], $note['cc']));
        $this->assertNotContains(NoteSerializer::PUBLIC_STREAM, array_merge($note['to'], $note['cc']));
        Queue::assertPushed(DeliverActivityJob::class, 1);
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => $job->inboxUrl === $member->deliveryInboxUrl());
    }

    public function test_reply_form_suggests_parent_and_mentions_and_keeps_user_text_editable(): void
    {
        Queue::fake();
        $mario = $this->createFullAccount('mario');
        $owner = $this->createFullAccount('owner');
        $anna = $this->createRemoteActor('anna', 'anna.example');
        $mentioned = $this->createRemoteActor('mentioned', 'mentioned.example');
        $post = Post::create(['actor_id' => $owner->actor->id, 'body' => 'Thread', 'published_at' => now()]);
        $taggedActors = [$owner->actor, $mario->actor, $anna, $mentioned];
        $parent = app(RemoteNoteUpserter::class)->upsertComment([
            'inReplyTo' => NoteSerializer::postUri($post),
            'tag' => array_map(fn ($actor) => ['type' => 'Mention', 'href' => $actor->activityPubId()], $taggedActors),
        ], $anna->uri.'/comments/1', $anna, 'Parent', $post, null);

        $response = $this->actingAs($mario)->get(route('posts.show', $post))->assertOk();
        preg_match('~id="risposta-testo-'.$parent->id.'".*?>(.*?)</textarea>~s', $response->getContent(), $textarea);
        $this->assertEqualsCanonicalizing(
            ['@'.$anna->handle(), '@'.$owner->actor->handle(), '@'.$mentioned->handle()],
            preg_split('/\s+/', trim($textarea[1])),
        );
        $this->post(route('comments.store', $post), ['body' => 'I chose different text', 'parent_comment_id' => $parent->id])->assertRedirect();
        $comment = Comment::where('actor_id', $mario->actor->id)->sole();
        $this->assertSame('I chose different text', $comment->body);
        $this->assertSame(0, $comment->mentions()->count());
    }
}

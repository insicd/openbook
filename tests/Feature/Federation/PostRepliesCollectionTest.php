<?php

namespace Tests\Feature\Federation;

use App\Application\Services\CommunityRegistrar;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Replies\PostRepliesCollection;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesAccounts;
use Tests\TestCase;

class PostRepliesCollectionTest extends TestCase
{
    use CreatesAccounts, RefreshDatabase;

    public function test_public_replies_are_paginated_canonical_uris_without_deleted_comments(): void
    {
        $author = $this->createFullAccount('author');
        $post = Post::query()->create([
            'actor_id' => $author->actor->id, 'body' => 'A post', 'visibility' => Post::VISIBILITY_UNLISTED,
            'status' => Post::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $attributes = ['actor_id' => $author->actor->id, 'post_id' => $post->id, 'body' => 'A reply'];
        $root = Comment::query()->create($attributes);
        $root->forceFill(['created_at' => now()->subSecond()])->save();
        for ($i = 1; $i < PostRepliesCollection::PAGE_SIZE; $i++) {
            Comment::query()->create($attributes);
        }
        Comment::query()->create($attributes + ['status' => Comment::STATUS_DELETED]);
        $remoteUri = 'https://example.test/notes/nested';
        $last = Comment::query()->create($attributes + ['parent_comment_id' => $root->id, 'uri' => $remoteUri]);
        $last->forceFill(['created_at' => now()->addSecond()])->save();
        $post->forceFill(['comments_count' => PostRepliesCollection::PAGE_SIZE + 1])->save();

        $url = route('posts.replies', $post);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/activity+json; charset=utf-8')
            ->assertJsonPath('id', $url)->assertJsonPath('type', 'OrderedCollection')
            ->assertJsonPath('first', $url.'?page=1')->assertJsonPath('totalItems', PostRepliesCollection::PAGE_SIZE + 1);
        $this->get($url.'?page=1')->assertOk()->assertJsonPath('type', 'OrderedCollectionPage')
            ->assertJsonPath('partOf', $url)->assertJsonPath('orderedItems.0', $remoteUri)
            ->assertJsonCount(PostRepliesCollection::PAGE_SIZE, 'orderedItems')->assertJsonPath('next', $url.'?page=2');
        $this->get($url.'?page=2')->assertOk()->assertJsonPath('orderedItems', [route('comments.show', $root)])
            ->assertJsonPath('prev', $url.'?page=1')->assertJsonMissingPath('next');
        $this->get($url.'?page=0')->assertNotFound();
    }

    public function test_private_community_and_deleted_posts_do_not_publish_replies(): void
    {
        $owner = $this->createFullAccount('owner');
        $community = app(CommunityRegistrar::class)->register($owner, [
            'slug' => 'private', 'name' => 'Private community', 'is_private' => true,
        ]);
        $post = Post::query()->create([
            'actor_id' => $owner->actor->id, 'community_id' => $community->id, 'body' => 'Private',
            'visibility' => Post::VISIBILITY_PUBLIC, 'status' => Post::STATUS_PUBLISHED, 'published_at' => now(),
        ]);
        $url = route('posts.replies', $post);
        $this->actingAs($owner)->get($url.'?page=1')->assertNotFound();
        $post->update(['community_id' => null, 'status' => Post::STATUS_DELETED]);
        $this->get($url)->assertNotFound();
    }

    public function test_migration_recounts_published_comments_at_every_depth(): void
    {
        $owner = $this->createFullAccount('owner');
        $post = Post::query()->create(['actor_id' => $owner->actor->id, 'body' => 'A post', 'published_at' => now()]);
        $empty = Post::query()->create(['actor_id' => $owner->actor->id, 'body' => 'Empty post', 'published_at' => now()]);
        $attributes = ['actor_id' => $owner->actor->id, 'post_id' => $post->id, 'body' => 'A reply'];
        $root = Comment::query()->create($attributes);
        Comment::query()->create($attributes + ['parent_comment_id' => $root->id, 'uri' => 'https://example.test/notes/1']);
        Comment::query()->create($attributes + ['parent_comment_id' => $root->id, 'status' => Comment::STATUS_DELETED]);
        $post->forceFill(['comments_count' => 1])->save();
        $empty->forceFill(['comments_count' => 4])->save();

        $migration = require database_path('migrations/2026_12_01_000000_recount_post_comments.php');
        $migration->up();
        $migration->up();

        $this->assertSame(2, $post->fresh()->comments_count);
        $this->assertSame(0, $empty->fresh()->comments_count);
    }
}

<?php

namespace Tests\Feature\Rest;

use App\Application\Services\ActorBlockManager;
use App\Domain\Accounts\User;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Jobs\Federation\DeliverActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\Concerns\UsesPassportKeys;
use Tests\TestCase;

class CollectionTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase, UsesPassportKeys;

    private User $viewer;

    protected function setUp(): void
    {
        parent::setUp();
        $this->configurePassportKeys();
        $this->viewer = $this->createFullAccount('collectionviewer');
        Passport::actingAs($this->viewer, ['api'], 'rest');
        $this->withToken('test-token');
        Http::preventStrayRequests();
    }

    public function test_creation_with_an_item_and_repeated_changes_are_shared_with_the_web_picker(): void
    {
        Queue::fake([DeliverActivityJob::class]);
        $post = $this->makePost($this->viewer->actor);
        $person = $this->createRemoteActor('profile');
        $response = $this->postJson('/rest/v1/collections', [
            'collectionName' => 'Archive', 'collectionVisibility' => 'private', 'postId' => $post->id,
        ])->assertCreated()->assertJsonPath('collectionOwner.personId', $this->viewer->actor->id)
            ->assertJsonPath('collectionDescription', null)->assertJsonMissingPath('collectionContainsItem');
        $id = $response->json('collectionId');
        $url = "/rest/v1/collections/{$id}";
        $response->assertHeader('Location', url($url));
        $this->collection($this->viewer->actor, 'Later')->posts()->attach($post->id);
        $this->collection($this->viewer->actor, 'Travel');

        $picker = '/rest/v1/me/collections?postId='.$post->id;
        $page = $this->getJson($picker.'&limit=1')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.collectionName', 'Archive')->assertJsonPath('0.collectionContainsItem', true);
        $next = $this->nextUrl($page->headers->get('Link'));
        $this->assertStringContainsString('after='.$id, $next);
        $this->assertStringContainsString('postId='.$post->id, $next);
        $this->getJson($next)->assertOk()
            ->assertJsonPath('0.collectionName', 'Later')->assertJsonPath('0.collectionContainsItem', true);
        $this->getJson($picker)->assertOk()->assertJsonPath('2.collectionContainsItem', false);
        $this->getJson('/rest/v1/me/collections')->assertOk()->assertJsonMissingPath('0.collectionContainsItem');

        $this->patchJson($url, ['collectionVisibility' => 'public', 'collectionDescription' => '*Trip notes*'])
            ->assertOk()->assertJsonPath('collectionVisibility', 'public')->assertJsonPath('collectionDescription', '*Trip notes*');
        $this->patchJson($url, ['collectionDescription' => null])->assertOk()
            ->assertJsonPath('collectionVisibility', 'public')->assertJsonPath('collectionDescription', null);

        $this->putJson($url.'/persons/'.$person->id)->assertNoContent();
        $this->putJson($url.'/persons/'.$person->id)->assertNoContent();
        Queue::assertPushed(DeliverActivityJob::class, fn ($job) => ($job->activity['type'] ?? null) === 'FeatureRequest');
        $this->getJson('/rest/v1/me/collections?personId='.$person->id)->assertOk()
            ->assertJsonPath('0.collectionContainsItem', true)->assertJsonPath('1.collectionContainsItem', false);
        $this->getJson($url.'/persons')->assertOk()->assertJsonCount(1)->assertJsonPath('0.personId', $person->id);
        $this->deleteJson($url.'/persons/'.$person->id)->assertNoContent();
        $this->deleteJson($url.'/persons/'.$person->id)->assertNoContent();
        $this->getJson($url.'/persons')->assertOk()->assertExactJson([]);

        $this->deleteJson($url.'/posts/'.$post->id)->assertNoContent();
        $this->deleteJson($url.'/posts/'.$post->id)->assertNoContent();
        $this->getJson('/rest/v1/posts/'.$post->id)->assertOk()->assertJsonPath('postMyInteractions.postBookmarked', true);
        $this->putJson($url.'/posts/'.$post->id)->assertNoContent();
        $this->putJson($url.'/posts/'.$post->id)->assertNoContent();
        $this->getJson($url.'/posts')->assertOk()->assertJsonCount(1)->assertJsonPath('0.postId', $post->id);

        $this->actingAs($this->viewer, 'web')->get(route('collections.picker', $post))
            ->assertOk()->assertSeeInOrder(['Archive', 'Later', 'Travel']);
    }

    public function test_the_owner_and_visitors_see_the_same_visibility_rules_as_the_website(): void
    {
        $owner = $this->createFullAccount('collectionowner');
        $ownerActor = $owner->actor;
        $author = $this->createRemoteActor('author', overrides: ['can_collect' => 'nobody']);
        $public = $this->collection($ownerActor, 'Public', 'public');
        $secret = $this->collection($ownerActor, 'Secret');
        $allowed = $this->makePost($ownerActor);
        $restricted = $this->makePost($ownerActor, Post::VISIBILITY_FOLLOWERS);
        $disallowed = $this->makePost($author);
        $public->posts()->attach([$allowed->id, $restricted->id, $disallowed->id]);
        $profile = '/rest/v1/persons/'.$ownerActor->id.'/collections';
        $url = '/rest/v1/collections/'.$public->id;
        $secretUrl = '/rest/v1/collections/'.$secret->id;

        $this->getJson($profile)->assertOk()->assertJsonCount(1)->assertJsonPath('0.collectionId', $public->id);
        $this->getJson($url.'/posts')->assertOk()->assertJsonCount(1)->assertJsonPath('0.postId', $allowed->id);
        $this->getJson($profile.'?after='.$secret->id)->assertUnprocessable()->assertJsonValidationErrors('after');
        $this->getJson($url.'/posts?after='.$disallowed->id)->assertUnprocessable()->assertJsonValidationErrors('after');
        foreach ([$secretUrl, $secretUrl.'/posts', $secretUrl.'/persons'] as $path) {
            $this->getJson($path)->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        }
        $this->getJson('/rest/v1/collections/'.Str::uuid())->assertNotFound();
        $this->patchJson($url, ['collectionVisibility' => 'private'])->assertForbidden();
        $this->putJson($url.'/posts/'.$allowed->id)->assertForbidden();
        $this->deleteJson($url.'/persons/'.$author->id)->assertForbidden();
        $this->getJson('/rest/v1/me/collections?postId='.$restricted->id)->assertNotFound();
        $this->postJson('/rest/v1/collections', [
            'collectionName' => 'Blocked', 'collectionVisibility' => 'private', 'postId' => $restricted->id,
        ])->assertNotFound();

        $etag = $this->getJson($url)->assertOk()->assertHeader('Vary', 'Authorization, Accept-Language')->headers->get('ETag');
        $this->getJson($url, ['If-None-Match' => $etag])->assertNotModified();
        $public->update(['visibility' => 'private']);
        $this->getJson($url, ['If-None-Match' => $etag])->assertNotFound();
        $this->withoutHeader('Authorization')->getJson($url, ['If-None-Match' => $etag])->assertUnauthorized();

        Passport::actingAs($owner, ['api'], 'rest');
        $this->withToken('test-token')->getJson($profile)->assertOk()->assertJsonCount(2);
        $this->getJson($url.'/posts')->assertOk()->assertJsonCount(3);
    }

    public function test_blocks_hide_public_collections_and_suggestions_without_preventing_removal_from_my_list(): void
    {
        $other = $this->createFullAccount('other')->actor;
        $owner = $this->createFullAccount('curator')->actor;
        $mine = $this->collection($this->viewer->actor, 'Mine');
        $public = $this->collection($owner, 'People', 'public');
        $hidden = $this->collection($other, 'Other', 'public');
        foreach ([$mine, $public] as $collection) {
            $collection->actors()->attach($other->id, ['created_at' => now()]);
        }
        $this->getJson('/rest/v1/collections/'.$public->id.'/persons')->assertJsonCount(1);
        app(ActorBlockManager::class)->set($this->viewer->actor, $other, true);
        $this->getJson('/rest/v1/collections/'.$hidden->id)->assertNotFound();
        $this->getJson('/rest/v1/collections/'.$public->id.'/persons')->assertOk()->assertJsonCount(0);
        $url = '/rest/v1/collections/'.$mine->id.'/persons';
        $this->getJson($url)->assertOk()->assertJsonCount(1);
        $this->deleteJson($url.'/'.$other->id)->assertNoContent();
    }

    public function test_content_lists_paginate_in_save_order_and_report_the_current_follow(): void
    {
        $collection = $this->collection($this->viewer->actor, 'Reading list');
        $first = $this->makePost($this->viewer->actor);
        $second = $this->makePost($this->viewer->actor);
        $undated = $this->makePost($this->viewer->actor);
        $older = $this->createRemoteActor('older');
        $newer = $this->createRemoteActor('newer');
        $hidden = $this->createRemoteActor('hidden', overrides: ['remote_suspended' => true]);
        $collection->posts()->attach([
            $first->id => ['created_at' => now()],
            $second->id => ['created_at' => now()->subDay()],
            $undated->id => ['created_at' => null],
        ]);
        $collection->actors()->attach([
            $older->id => ['created_at' => now()->subDay()],
            $newer->id => ['created_at' => now()->subHour()],
            $hidden->id => ['created_at' => now()],
        ]);
        Follow::create([
            'follower_id' => $this->viewer->actor->id, 'following_id' => $newer->id,
            'status' => Follow::STATUS_PENDING, 'requested_at' => now(),
        ]);

        $url = '/rest/v1/collections/'.$collection->id;
        $response = $this->getJson($url.'/persons?limit=1')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.personId', $newer->id)->assertJsonPath('0.followStatus', 'pending');
        $collection->actors()->attach($this->createRemoteActor('inserted')->id, ['created_at' => now()]);
        $this->getJson($this->nextUrl($response->headers->get('Link')))->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.personId', $older->id)->assertJsonPath('0.followStatus', 'none')->assertHeaderMissing('Link');
        $this->getJson($url.'/persons?after='.$hidden->id)->assertUnprocessable()->assertJsonValidationErrors('after');

        $response = $this->getJson($url.'/posts?limit=1')->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.postId', $first->id)->assertJsonPath('0.postMyInteractions.postBookmarked', true);
        $collection->posts()->attach($this->makePost($this->viewer->actor)->id, ['created_at' => now()->addSecond()]);
        $next = $this->nextUrl($response->headers->get('Link'));
        $secondPage = $this->getJson($next)->assertOk()->assertJsonCount(1)->assertJsonPath('0.postId', $second->id);
        $this->getJson($this->nextUrl($secondPage->headers->get('Link')))->assertOk()->assertJsonCount(1)
            ->assertJsonPath('0.postId', $undated->id)->assertHeaderMissing('Link');
        $collection->posts()->detach($first->id);
        $this->getJson($next)->assertUnprocessable()->assertJsonValidationErrors('after');
    }

    public function test_collection_lists_share_their_after_anchor_between_rest_and_web(): void
    {
        for ($i = 0; $i < 21; $i++) {
            $this->collection($this->viewer->actor, 'Reading list');
        }
        $profile = '/rest/v1/persons/'.$this->viewer->actor->id.'/collections';
        $web = route('profile.collections', $this->viewer->actor->preferred_username);
        $firstPage = $this->getJson($profile)->assertOk()->assertJsonCount(20);
        $after = $firstPage->json('19.collectionId');
        $this->actingAs($this->viewer, 'web')->get($web)->assertOk()
            ->assertSee('href="'.$web.'?after='.$after.'" rel="next"', false);

        $this->collection($this->viewer->actor, 'Earlier list');
        $last = $this->getJson($this->nextUrl($firstPage->headers->get('Link')))->assertOk()
            ->assertJsonCount(1)->assertHeaderMissing('Link')->json('0.collectionId');
        $this->assertNotContains($last, $firstPage->json('*.collectionId'));
        $this->get($web.'?after='.$after)->assertOk()
            ->assertViewHas('collections', fn ($page) => $page->items->modelKeys() === [$last]);
    }

    public function test_web_collection_posts_continue_with_after(): void
    {
        $owner = $this->viewer->actor;
        $collection = $this->collection($owner, 'Posts');
        $savedAt = now()->subMinute();
        for ($i = 0; $i < 21; $i++) {
            $collection->posts()->attach($this->makePost($owner)->id, ['created_at' => $savedAt]);
        }
        $posts = $collection->orderedPosts()->get();
        $web = route('collections.show', $collection);
        $next = $web.'?after='.$posts[19]->id;
        $this->actingAs($this->viewer, 'web')->get($web)->assertOk()->assertSee('data-next-url="'.$next.'"', false);
        $this->get($next)->assertOk()
            ->assertViewHas('posts', fn ($page) => $page->getCollection()->modelKeys() === [$posts[20]->id]);
    }

    public function test_remote_member_pages_use_the_publishers_order_with_nullable_positions(): void
    {
        $owner = $this->createRemoteActor('remoteorder', overrides: ['featured_collections_fetched_at' => now()]);
        $collection = Collection::create([
            'actor_id' => $owner->id, 'name' => 'Remote order', 'visibility' => 'public',
            'remote_uri' => $owner->uri.'/collections/1',
        ]);
        $collection->forceFill(['refreshed_at' => now()])->save();
        $unknownPosition = $this->makePost($owner);
        $later = $this->makePost($owner);
        $earlier = $this->makePost($owner);
        $collection->posts()->attach([
            $unknownPosition->id => ['position' => null],
            $later->id => ['position' => 20],
            $earlier->id => ['position' => 10],
        ]);
        $url = '/rest/v1/collections/'.$collection->id.'/posts?limit=1';
        $first = $this->getJson($url)->assertOk()->assertJsonPath('0.postId', $unknownPosition->id);
        $second = $this->getJson($this->nextUrl($first->headers->get('Link')))->assertOk()
            ->assertJsonPath('0.postId', $earlier->id);
        $this->getJson($this->nextUrl($second->headers->get('Link')))->assertOk()
            ->assertJsonPath('0.postId', $later->id)->assertHeaderMissing('Link');
    }

    public function test_the_profile_tab_and_detail_use_the_remote_cache_and_remove_withdrawn_collections(): void
    {
        $owner = $this->createRemoteActor('remoteowner');
        $root = $owner->uri.'/collections';
        $uri = $root.'/1';
        $owner->endpoints()->update(['featured_collections' => $root]);
        $post = $this->makePost($owner);
        $member = $this->createRemoteActor('member');
        $document = [
            'type' => 'FeaturedCollection', 'id' => $uri, 'attributedTo' => $owner->uri,
            'name' => 'Remote collection', 'discoverable' => true,
            'orderedItems' => [
                ['type' => 'FeaturedItem', 'featuredObject' => $post->uri],
                ['type' => 'FeaturedItem', 'featuredObject' => $member->uri],
            ],
        ];
        $indexItems = [$document];
        Http::fake(function ($request) use ($root, $uri, $document, &$indexItems) {
            return match ($request->url()) {
                $root => Http::response(['type' => 'Collection', 'items' => $indexItems]),
                $uri => Http::response($document),
                default => Http::response('', 404),
            };
        });
        $response = $this->getJson('/rest/v1/persons/'.$owner->id.'/collections')->assertOk()
            ->assertJsonCount(1)->assertJsonPath('0.collectionName', 'Remote collection');
        $url = '/rest/v1/collections/'.$response->json('0.collectionId');
        $etag = $this->getJson($url)->assertOk()->headers->get('ETag');
        $this->getJson($url.'/posts')->assertOk()->assertJsonPath('0.postId', $post->id);
        $this->getJson($url.'/persons')->assertOk()->assertJsonPath('0.personId', $member->id);
        $this->assertCount(1, Http::recorded(fn ($request) => $request->url() === $root));
        $this->assertCount(1, Http::recorded(fn ($request) => $request->url() === $uri));
        $this->patchJson($url, ['collectionDescription' => 'Changed'])->assertForbidden();

        $indexItems = [];
        $owner->refresh()->forceFill(['featured_collections_fetched_at' => null])->save();
        $this->getJson($url, ['If-None-Match' => $etag])->assertNotFound();
    }

    public function test_a_suspended_remote_owner_cannot_show_cached_collections_on_rest_or_web(): void
    {
        $owner = $this->createRemoteActor('remoteowner', overrides: ['remote_suspended' => true]);
        $collection = Collection::create([
            'actor_id' => $owner->id, 'name' => 'Cached collection', 'visibility' => 'public',
            'remote_uri' => $owner->uri.'/collections/1',
        ]);

        $this->getJson('/rest/v1/persons/'.$owner->id.'/collections')->assertNotFound();
        $this->getJson('/rest/v1/collections/'.$collection->id)->assertNotFound();
        $this->actingAs($this->viewer, 'web')->get(route('actors.collections', $owner))->assertNotFound();
        $this->get(route('actors.collection', [$owner, $collection]))->assertNotFound();
        Http::assertNothingSent();
    }

    public function test_filters_and_creation_validate_input_and_unknown_items_use_problem_details(): void
    {
        $uuid = (string) Str::uuid();
        $this->getJson('/rest/v1/me/collections?postId='.$uuid.'&personId='.$uuid)->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['postId']]);
        $this->getJson('/rest/v1/me/collections?postId='.$uuid)->assertNotFound();
        $this->getJson('/rest/v1/me/collections?limit=101&page=0')->assertUnprocessable()
            ->assertJsonStructure(['errors' => ['limit', 'page']]);
        $this->getJson('/rest/v1/me/collections?after=bad')->assertUnprocessable()->assertJsonValidationErrors('after');
        $this->postJson('/rest/v1/collections', ['collectionName' => 'Reading', 'collectionVisibility' => 'followers'])
            ->assertUnprocessable()->assertJsonStructure(['errors' => ['collectionVisibility']]);
        $this->postJson('/rest/v1/collections', ['collectionName' => 'Reading', 'collectionVisibility' => 'private', 'personId' => $uuid])
            ->assertNotFound()->assertHeader('Content-Type', 'application/problem+json');
        $this->assertDatabaseCount('collections', 0);
    }

    private function collection(Actor $owner, string $name, string $visibility = 'private'): Collection
    {
        return Collection::create(['actor_id' => $owner->id, 'name' => $name, 'visibility' => $visibility]);
    }

    private function makePost(Actor $author, string $visibility = Post::VISIBILITY_PUBLIC): Post
    {
        return Post::create([
            'actor_id' => $author->id, 'body' => 'A saved post', 'status' => Post::STATUS_PUBLISHED,
            'visibility' => $visibility, 'published_at' => now(), 'uri' => $author->uri.'/posts/'.Str::uuid(),
        ]);
    }

    private function nextUrl(string $link): string
    {
        $this->assertMatchesRegularExpression('/^<[^>]+>; rel="next"$/', $link);

        return Str::between($link, '<', '>');
    }
}

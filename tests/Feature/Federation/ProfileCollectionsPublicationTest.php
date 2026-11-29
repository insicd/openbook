<?php

namespace Tests\Feature\Federation;

use App\Application\Services\CommunityRegistrar;
use App\Application\Services\PublicWebVisibility;
use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Collections\CollectionFeatureFederation;
use App\Infrastructure\Database\SystemSetting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class ProfileCollectionsPublicationTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private const AP = ['Accept' => 'application/activity+json'];

    public function test_actor_advertises_a_paginated_index_of_only_its_public_profile_collections(): void
    {
        config(['openbook.feed.per_page' => 1]);
        $curator = $this->createFullAccount('curator')->actor;
        $member = $this->createFullAccount('member')->actor;
        $public = $this->collection($curator, 'First profiles', 'public');
        $public->actors()->attach($member);
        $second = $this->collection($curator, 'Second profiles', 'public');
        $second->actors()->attach($member);
        $private = $this->collection($curator, 'Private profiles', 'private');
        $private->actors()->attach($member);
        $this->collection($curator, 'Posts only', 'public')->posts()->attach($this->published($curator));
        $this->collection($member, 'Other curator', 'public')->actors()->attach($curator);

        $index = $this->get('/users/curator', self::AP)->assertOk()->json('featuredCollections');
        $this->assertSame(url('/users/curator/collections'), $index);
        $first = $this->get($index, self::AP)->assertOk()->assertJsonPath('totalItems', 2)->json('first');
        $page = $this->get($first, self::AP)->assertOk()->assertJsonPath('partOf', $index)
            ->assertJsonPath('orderedItems', [route('collections.show', $public)]);
        $this->get($page->json('next'), self::AP)->assertOk()->assertJsonMissingPath('next')
            ->assertJsonPath('orderedItems', [route('collections.show', $second)]);
    }

    public function test_a_mixed_collection_exposes_authorized_profile_references_in_saved_order(): void
    {
        Http::preventStrayRequests();
        Queue::fake();
        $account = $this->createFullAccount('curator');
        $local = $this->createFullAccount('member')->actor;
        $remote = $this->createRemoteActor('remote');
        $suspended = $this->createRemoteActor('hidden', overrides: ['remote_suspended' => true]);
        $privateGroup = app(CommunityRegistrar::class)->register($account, ['name' => 'Private group', 'slug' => 'privategroup', 'is_private' => true])->actor;
        $collection = $this->collection($account->actor, 'Mixed collection', 'public');
        $collection->update(['description' => 'Some **recommended** profiles.']);
        $post = $this->published($account->actor);
        $collection->posts()->attach($post);
        $collection->actors()->attach([
            $local->id => ['created_at' => now()->subDay()],
            $remote->id => ['created_at' => now()],
            $suspended->id => ['created_at' => now()],
            $privateGroup->id => ['created_at' => now()],
        ]);
        $url = route('collections.show', $collection);
        $federation = app(CollectionFeatureFederation::class);
        $federation->publish($collection);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('totalItems', 1);
        $feature = $collection->features()->where('target_id', $remote->id)->sole();
        $this->assertSame(CollectionFeature::PENDING, $feature->state);
        $federation->receiveResponse(['object' => $feature->request_uri, 'result' => $remote->uri.'/authorization'], $remote, true);

        $this->get($url)->assertOk()->assertSee('Original post');
        $response = $this->get($url, self::AP)->assertOk()->assertHeader('Vary', 'Accept')
            ->assertHeader('Content-Type', 'application/activity+json; charset=utf-8')
            ->assertJsonPath('type', 'FeaturedCollection')->assertJsonPath('id', $url)
            ->assertJsonPath('url', $url)->assertJsonPath('attributedTo', $account->actor->activityPubId())
            ->assertJsonPath('sensitive', false)
            ->assertJsonPath('totalItems', 2)->assertJsonPath('summary', '<p>Some <strong>recommended</strong> profiles.</p>')
            ->assertJsonPath('orderedItems.0.type', 'FeaturedItem')
            ->assertJsonPath('orderedItems.0.featuredObject', $remote->activityPubId())
            ->assertJsonPath('orderedItems.1.featuredObject', $local->activityPubId())
            ->assertJsonPath('orderedItems.0.featureAuthorization', $remote->uri.'/authorization')->assertDontSee($post->id)
            ->assertDontSee($suspended->activityPubId())->assertDontSee($privateGroup->activityPubId());
        $this->assertStringStartsWith($url.'#profile-', $response->json('orderedItems.0.id'));
        Http::assertNothingSent();

        SystemSetting::put(PublicWebVisibility::KEY_MODE, PublicWebVisibility::CLOSED);
        $this->get($url)->assertRedirect(route('login'));
        $this->get($url, self::AP)->assertOk();
        $collection->update(['visibility' => 'private']);
        $this->get($url, self::AP)->assertNotFound();
        $this->actingAs($account)->get($url, self::AP)->assertNotFound();
        $this->get('/users/curator/collections', self::AP)->assertOk()->assertJsonPath('totalItems', 0);
    }

    private function collection(Actor $owner, string $name, string $visibility): Collection
    {
        return Collection::create(['actor_id' => $owner->id, 'name' => $name, 'visibility' => $visibility]);
    }

    private function published(Actor $actor): Post
    {
        return Post::create([
            'actor_id' => $actor->id, 'body' => 'Original post', 'published_at' => now(),
            'visibility' => Post::VISIBILITY_PUBLIC, 'status' => Post::STATUS_PUBLISHED,
        ]);
    }
}

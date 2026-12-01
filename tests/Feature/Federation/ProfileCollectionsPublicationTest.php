<?php

namespace Tests\Feature\Federation;

use App\Application\Services\CommunityRegistrar;
use App\Application\Services\PublicWebVisibility;
use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Collections\CollectionFeatureFederation;
use App\Federation\Inbox\InboxActivityProcessor;
use App\Federation\Inbox\InboxItem;
use App\Federation\Serialization\NoteSerializer;
use App\Infrastructure\Database\SystemSetting;
use App\Jobs\Federation\DeliverActivityJob;
use App\Jobs\Federation\ResolveCollectionItemJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class ProfileCollectionsPublicationTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private const AP = ['Accept' => 'application/activity+json'];

    public function test_actor_advertises_a_paginated_index_of_its_public_collections_with_profiles_or_visible_posts(): void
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
        $postsOnly = $this->collection($curator, 'Posts only', 'public');
        $postsOnly->posts()->attach($this->published($curator));
        $hidden = $this->published($curator);
        $hidden->update(['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $hiddenCollection = $this->collection($curator, 'Hidden posts', 'public');
        $hiddenCollection->posts()->attach($hidden);
        $this->collection($member, 'Other curator', 'public')->actors()->attach($curator);

        $index = $this->get('/users/curator', self::AP)->assertOk()->json('featuredCollections');
        $this->assertSame(url('/users/curator/collections'), $index);
        $first = $this->get($index, self::AP)->assertOk()->assertJsonPath('totalItems', 3)->json('first');
        $page = $this->get($first, self::AP)->assertOk()->assertJsonPath('partOf', $index)
            ->assertJsonPath('orderedItems', [route('collections.show', $public)]);
        $page = $this->get($page->json('next'), self::AP)->assertOk()
            ->assertJsonPath('orderedItems', [route('collections.show', $postsOnly)]);
        $this->get($page->json('next'), self::AP)->assertOk()->assertJsonMissingPath('next')
            ->assertJsonPath('orderedItems', [route('collections.show', $second)]);
        $this->get(route('collections.show', $hiddenCollection), self::AP)->assertNotFound();
    }

    public function test_a_mixed_collection_exposes_authorized_profiles_and_public_collectable_posts(): void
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
        $author = $this->createFullAccount('optout')->actor;
        $author->update(['can_collect' => 'nobody']);
        $optedOutPost = $this->published($author);
        $privateGroupPost = $this->published($account->actor);
        $privateGroupPost->update(['community_id' => $privateGroup->community->id]);
        $collection->posts()->attach([$post->id, $optedOutPost->id, $privateGroupPost->id]);
        $collection->actors()->attach([
            $local->id => ['created_at' => now()->subDay()],
            $remote->id => ['created_at' => now()],
            $suspended->id => ['created_at' => now()],
            $privateGroup->id => ['created_at' => now()],
        ]);
        $url = route('collections.show', $collection);
        $federation = app(CollectionFeatureFederation::class);
        $federation->publish($collection);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('totalItems', 2);
        $feature = $collection->features()->where('target_id', $remote->id)->sole();
        $this->assertSame(CollectionFeature::PENDING, $feature->state);
        $federation->receiveResponse(['object' => $feature->request_uri, 'result' => $remote->uri.'/authorization'], $remote, true);

        $this->get($url)->assertOk()->assertSee('Original post');
        $response = $this->get($url, self::AP)->assertOk()->assertHeader('Vary', 'Accept')
            ->assertHeader('Content-Type', 'application/activity+json; charset=utf-8')
            ->assertJsonPath('type', 'FeaturedCollection')->assertJsonPath('id', $url)
            ->assertJsonPath('url', $url)->assertJsonPath('attributedTo', $account->actor->activityPubId())
            ->assertJsonPath('sensitive', false)
            ->assertJsonPath('totalItems', 3)->assertJsonPath('summary', '<p>Some <strong>recommended</strong> profiles.</p>')
            ->assertJsonPath('orderedItems.0.type', 'FeaturedItem')
            ->assertJsonPath('orderedItems.0.featuredObject', $remote->activityPubId())
            ->assertJsonPath('orderedItems.1.featuredObject', $local->activityPubId())
            ->assertJsonPath('orderedItems.0.featureAuthorization', $remote->uri.'/authorization')
            ->assertJsonPath('orderedItems.2.featuredObject', NoteSerializer::postUri($post))
            ->assertJsonMissingPath('orderedItems.2.featureAuthorization')
            ->assertDontSee('Original post')->assertDontSee($optedOutPost->id)->assertDontSee($privateGroupPost->id)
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

    public function test_a_second_openbook_imports_and_displays_posts_from_the_published_collection(): void
    {
        Queue::fake([ResolveCollectionItemJob::class]);
        $source = $this->createFullAccount('source')->actor;
        $author = $this->createFullAccount('articleauthor')->actor;
        $author->update(['can_collect' => 'followers']);
        Follow::create(['follower_id' => $source->id, 'following_id' => $author->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(), 'accepted_at' => now()]);
        $reader = $this->createFullAccount('reader');
        $remote = $this->createRemoteActor('source', 'other-openbook.example');
        $this->createRemoteActor('articleauthor', 'other-openbook.example', overrides: ['can_collect' => 'followers']);
        $first = $this->published($source);
        $first->update(['body' => 'First post in federation']);
        $second = $this->published($author);
        $second->update(['body' => 'Second post in federation']);
        $collection = $this->collection($source, 'Federated reading list', 'public');
        $collection->posts()->attach([
            $first->id => ['created_at' => now()],
            $second->id => ['created_at' => now()->subDay()],
        ]);

        // Use the originating OpenBook's actual HTTP documents in the receiving instance.
        $origin = 'https://other-openbook.example';
        $documents = $this->documentsFor($origin, ['/users/source', '/users/articleauthor', '/users/source/collections',
            '/users/source/collections?page=1', route('collections.show', $collection, false), '/posts/'.$first->id, '/posts/'.$second->id]);
        Http::fake(function ($request) use (&$documents) {
            return isset($documents[$request->url()]) ? Http::response($documents[$request->url()]) : null;
        });
        Http::preventStrayRequests();
        $remote->endpoints()->update(['featured_collections' => $origin.'/users/source/collections']);
        $this->actingAs($reader)->get(route('actors.collections', $remote))->assertOk()->assertSee('Federated reading list');
        $import = Collection::query()->where('actor_id', $remote->id)->sole();
        $detail = route('actors.collection', [$remote, $import]);
        $this->get($detail)->assertOk()->assertSeeInOrder(['First post in federation', 'Second post in federation']);
        Queue::assertNotPushed(ResolveCollectionItemJob::class);
        $this->assertSame([$origin.'/posts/'.$first->id, $origin.'/posts/'.$second->id], $import->orderedPosts()->pluck('posts.uri')->all());
        $this->assertEqualsCanonicalizing([$remote->uri, $origin.'/users/articleauthor'], $import->posts()->with('actor')->get()->pluck('actor.uri')->all());

        $documents[$import->remote_uri]['orderedItems'] = [$documents[$import->remote_uri]['orderedItems'][1]];
        $documents[$import->remote_uri]['totalItems'] = 1;
        $update = ['type' => 'Update', 'actor' => $remote->uri, 'id' => $remote->uri.'#update', 'object' => $documents[$import->remote_uri]];
        $status = app(InboxActivityProcessor::class)->process(new InboxItem([
            'activity_type' => 'Update', 'actor_uri' => $remote->uri, 'signature_valid' => true,
            'payload' => json_encode($update, JSON_THROW_ON_ERROR),
        ]));
        $this->assertSame(InboxItem::STATUS_PROCESSED, $status);
        $this->assertSame(2, $import->posts()->count());
        $this->get($detail)->assertOk()->assertSee('Second post in federation')->assertDontSee('First post in federation');
        $this->assertSame(1, $import->posts()->count());
    }

    public function test_a_second_openbook_displays_a_friendica_profile_without_an_authorization(): void
    {
        Queue::fake([DeliverActivityJob::class, ResolveCollectionItemJob::class]);
        $source = $this->createFullAccount('source');
        $origin = 'https://other-openbook.example';
        $follower = $this->createRemoteActor('follower', 'receiving-openbook.example');
        $uri = 'https://friendica.example/profile/friend';
        $friendicaDocument = [
            '@context' => ['https://www.w3.org/ns/activitystreams', 'https://w3id.org/security/v1'],
            'id' => $uri, 'type' => 'Person', 'preferredUsername' => 'friend', 'name' => 'Friendica profile',
            'inbox' => 'https://friendica.example/inbox/friend',
            'featured' => 'https://friendica.example/featured/friend',
            'publicKey' => ['id' => $uri.'#main-key', 'owner' => $uri, 'publicKeyPem' => $follower->key->public_key],
        ];
        $documents = [$uri => $friendicaDocument];
        Http::fake(function ($request) use (&$documents) {
            return isset($documents[$request->url()]) ? Http::response($documents[$request->url()]) : null;
        });
        Http::preventStrayRequests();
        $resolver = app(RemoteActorResolver::class);
        $friend = $resolver->resolveByUri($uri);
        $this->assertFalse($friend->endpoints->declares_feature_policy);

        $collection = $this->collection($source->actor, 'Federated profiles', 'public');
        $post = $this->published($source->actor);
        $collection->posts()->attach($post);
        Follow::create(['follower_id' => $follower->id, 'following_id' => $source->actor->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(), 'accepted_at' => now()]);
        $this->actingAs($source)->post(route('collections.actors.save', [$collection, $friend]))->assertRedirect();
        $detailPath = route('collections.show', $collection, false);
        $this->get($detailPath, self::AP)->assertOk()->assertJsonPath('orderedItems.0.featuredObject', $uri)
            ->assertJsonMissingPath('orderedItems.0.featureAuthorization');
        $this->assertSame(0, $collection->features()->count());
        Queue::assertNotPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'FeatureRequest');
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update'
            && $job->activity['object']['orderedItems'][0]['featuredObject'] === $uri);

        $documents += $this->documentsFor($origin, ['/users/source', '/users/source/collections', '/users/source/collections?page=1',
            $detailPath, '/posts/'.$post->id]);

        $documents[$uri]['interactionPolicy'] = ['canFeature' => ['automaticApproval' => [$uri]]];
        $this->assertTrue($resolver->refresh($friend)->endpoints->declares_feature_policy);
        $this->get($detailPath, self::AP)->assertOk()->assertJsonMissing(['featuredObject' => $uri]);
        $activity = ['id' => $uri.'#update', 'type' => 'Update', 'actor' => $uri, 'object' => $friendicaDocument];
        $status = app(InboxActivityProcessor::class)->process(new InboxItem([
            'activity_type' => 'Update', 'actor_uri' => $uri, 'signature_valid' => true,
            'payload' => json_encode($activity, JSON_THROW_ON_ERROR),
        ]));
        $this->assertSame(InboxItem::STATUS_PROCESSED, $status);
        $this->assertTrue($friend->fresh('endpoints')->endpoints->declares_feature_policy);
        $this->get($detailPath, self::AP)->assertOk()->assertJsonMissing(['featuredObject' => $uri]);
        unset($documents[$uri]['interactionPolicy']);
        $documents[$uri]['https://gotosocial.org/ns#interactionPolicy'] = [['https://w3id.org/fep/7aa9#canFeature' => []]];
        $this->assertTrue($resolver->refresh($friend)->endpoints->declares_feature_policy);
        unset($documents[$uri]);
        $this->assertNull($resolver->refresh($friend));
        $this->get($detailPath, self::AP)->assertOk()->assertJsonMissing(['featuredObject' => $uri]);
        $documents[$uri] = $friendicaDocument;
        $this->assertFalse($resolver->refresh($friend)->endpoints->declares_feature_policy);
        $this->delete(route('collections.actors.remove', [$collection, $friend]))->assertRedirect();
        $lastUpdate = Queue::pushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update')->last();
        $this->assertNotContains($uri, array_column($lastUpdate->activity['object']['orderedItems'], 'featuredObject'));

        $sourceConnection = DB::getDefaultConnection();
        config(['database.connections.receiver' => config('database.connections.'.$sourceConnection)]);
        DB::setDefaultConnection('receiver');
        try {
            $this->artisan('migrate')->assertSuccessful();
            $reader = $this->createFullAccount('reader');
            $remote = $resolver->resolveByUri($origin.'/users/source');
            $this->actingAs($reader)->get(route('actors.collections', $remote))->assertOk()->assertSee('Federated profiles');
            $import = Collection::query()->where('actor_id', $remote->id)->sole();
            $this->get(route('actors.collection', [$remote, $import]))->assertOk()->assertSee($friendicaDocument['name']);
            $this->assertSame($uri, $import->actors()->sole()->uri);
        } finally {
            DB::setDefaultConnection($sourceConnection);
            DB::purge('receiver');
        }
        Queue::assertNotPushed(ResolveCollectionItemJob::class);
    }

    public function test_first_and_last_posts_change_the_index_other_post_edits_update_the_collection(): void
    {
        Queue::fake([DeliverActivityJob::class]);
        $curator = $this->createFullAccount('curator');
        $follower = $this->createRemoteActor('follower');
        Follow::create(['follower_id' => $follower->id, 'following_id' => $curator->actor->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(), 'accepted_at' => now()]);
        $collection = $this->collection($curator->actor, 'Public bookmarks', 'public');
        $first = $this->published($curator->actor);
        $second = $this->published($curator->actor);

        $this->actingAs($curator)->post(route('collections.save', [$collection, $first]))->assertRedirect();
        $this->post(route('collections.save', [$collection, $second]))->assertRedirect();
        $this->post(route('collections.save', [$collection, $second]))->assertRedirect();
        $first->update(['visibility' => Post::VISIBILITY_FOLLOWERS]);
        $this->delete(route('collections.remove', [$collection, $first]))->assertRedirect();
        $this->delete(route('collections.remove', [$collection, $second]))->assertRedirect();
        $activities = Queue::pushed(DeliverActivityJob::class)->map->activity;
        $this->assertSame(['Add', 'Update', 'Update', 'Remove'], $activities->pluck('type')->all());
        $this->assertSame([NoteSerializer::postUri($second)], array_column($activities[2]['object']['orderedItems'], 'featuredObject'));
    }

    private function documentsFor(string $origin, array $paths): array
    {
        $documents = [];
        foreach ($paths as $path) {
            $payload = $this->get($path, self::AP)->assertOk()->json();
            $documents[$origin.$path] = json_decode(str_replace(url('/'), $origin,
                json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)), true, flags: JSON_THROW_ON_ERROR);
        }

        return $documents;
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

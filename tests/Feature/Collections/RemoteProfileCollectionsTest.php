<?php

namespace Tests\Feature\Collections;

use App\Domain\Collections\Collection;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Resolution\ObjectResolver;
use App\Jobs\Federation\ResolveCollectionActorJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class RemoteProfileCollectionsTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private const ROOT = 'https://remoto.example/ap/users/1/featured_collections';

    private const URI = 'https://remoto.example/ap/users/1/collections/2';

    public function test_public_remote_collection_uses_cached_actors_and_resolves_unknown_uris_without_checking_consent(): void
    {
        Queue::fake([ResolveCollectionActorJob::class]);
        $curator = $this->createRemoteActor('filippo');
        $known = $this->createRemoteActor('known');
        $viewer = $this->createFullAccount('viewer');
        $unknownUri = 'https://other.example/ap/users/105';
        Follow::create([
            'follower_id' => $viewer->actor->id, 'following_id' => $known->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(),
        ]);
        $document = $this->document($curator) + ['orderedItems' => [
            ['type' => 'FeaturedItem', 'featuredObject' => $unknownUri, 'featureAuthorization' => 'https://other.example/stamp'],
            ['type' => 'FeaturedItem', 'featuredObject' => $known->uri],
            ['type' => 'FeaturedItem', 'featuredObject' => $known->uri],
        ]];
        $unlisted = ['id' => self::URI.'-unlisted', 'name' => 'Unlisted list', 'discoverable' => false] + $document;
        $foreign = ['id' => self::URI.'-foreign', 'name' => 'Foreign list', 'attributedTo' => $known->uri] + $document;
        Http::fake([
            $curator->uri => Http::response($this->actorDocument($curator, $curator->uri, 'filippo') + ['featuredCollections' => self::ROOT]),
            self::ROOT.'?page=1' => Http::response([
                'type' => 'CollectionPage', 'partOf' => self::ROOT, 'items' => [$document, $unlisted, $foreign], 'next' => self::ROOT,
            ]),
            self::ROOT => Http::response(['type' => 'Collection', 'totalItems' => 3, 'first' => self::ROOT.'?page=1']),
            self::URI => Http::response($document),
            $unknownUri => Http::response($this->actorDocument($curator, $unknownUri, 'newmember')),
            '*' => Http::response('', 404),
        ]);

        $this->actingAs($viewer)->get(route('actors.show', $curator))->assertOk();
        Http::assertNotSent(fn ($request): bool => str_starts_with($request->url(), self::ROOT));

        $tab = route('actors.collections', $curator);
        $this->get($tab)->assertOk()->assertSeeInOrder(['Voci di Donne', 'Descrizione della raccolta', '<p>'.__('openbook.collections.public').'</p>'], false)
            ->assertDontSee('Unlisted list')->assertDontSee('Foreign list');
        $this->get($tab)->assertOk()->assertSee('Voci di Donne');
        Http::assertNotSent(fn ($request): bool => $request->url() === self::URI || $request->url() === $unknownUri);
        $collection = Collection::sole();
        $detail = route('actors.collection', [$curator, $collection]);
        $this->get($detail)->assertOk()->assertSee('Descrizione della raccolta')
            ->assertSee('href="'.$tab.'"', false)->assertSee('@known@remoto.example')
            ->assertSee('>'.__('openbook.follow.already_following').'</button>', false)
            ->assertDontSee(__('openbook.collections.edit_description'));
        Queue::assertPushed(ResolveCollectionActorJob::class, 1);
        $job = Queue::pushed(ResolveCollectionActorJob::class)->sole();
        $job->handle(app(ObjectResolver::class));

        $this->get($detail)->assertOk()->assertSeeInOrder(['@newmember@other.example', '@known@remoto.example']);
        $this->assertSame([0, 1], $collection->actors()->orderByPivot('position')->pluck('collection_actors.position')->map(fn ($position): int => (int) $position)->all());
        $this->get(route('actors.collection', [$known, $collection]))->assertNotFound();
        $this->post(route('collections.actors.save', [$collection, $viewer->actor]))->assertForbidden();
        Http::assertNotSent(fn ($request): bool => $request->url() === 'https://other.example/stamp');
        $this->assertCount(1, Http::recorded(fn ($request): bool => $request->url() === self::ROOT));
        $this->assertCount(1, Http::recorded(fn ($request): bool => $request->url() === self::URI));
    }

    public function test_a_failed_refresh_keeps_the_snapshot_and_a_complete_empty_index_removes_it(): void
    {
        $viewer = $this->createFullAccount('viewer');
        $curator = $this->createRemoteActor('filippo');
        $curator->endpoints()->update(['featured_collections' => self::ROOT]);
        $collection = Collection::create([
            'actor_id' => $curator->id, 'remote_uri' => self::URI, 'name' => 'Previously listed', 'visibility' => 'public',
        ]);
        $tab = route('actors.collections', $curator);
        $index = null;
        Http::fake(function ($request) use (&$index) {
            if ($index !== null && $request->url() === self::ROOT) {
                return Http::response($index);
            }

            return Http::response('', 503);
        });

        $this->actingAs($viewer)->get($tab)->assertOk()->assertSee('Previously listed');
        $this->get($tab)->assertOk()->assertSee('Previously listed');
        $this->assertCount(1, Http::recorded(fn ($request): bool => $request->url() === self::ROOT));

        $this->travel(24)->hours();
        $index = ['type' => 'Collection', 'totalItems' => 2, 'items' => []];
        $this->get($tab)->assertOk()->assertSee('Previously listed');

        $this->travel(24)->hours();
        $index = ['type' => 'Collection', 'totalItems' => 0];
        $this->get($tab)->assertOk()->assertDontSee('Previously listed');
        $this->get(route('actors.collection', [$curator, $collection]))->assertNotFound();
        $this->get($tab)->assertOk();
        $this->assertCount(3, Http::recorded(fn ($request): bool => $request->url() === self::ROOT));
    }

    public function test_the_collections_tab_does_not_fetch_other_timelines_or_replace_a_collection_owned_by_another_actor(): void
    {
        $viewer = $this->createFullAccount('viewer');
        $curator = $this->createRemoteActor('filippo');
        $other = $this->createRemoteActor('other');
        $curator->endpoints()->update(['featured_collections' => self::ROOT, 'featured' => $curator->uri.'/pins']);
        $existing = Collection::create([
            'actor_id' => $other->id, 'remote_uri' => self::URI, 'name' => 'Original title', 'visibility' => 'public',
        ]);
        Http::fake([
            self::ROOT => Http::response(['type' => 'Collection', 'items' => [$this->document($curator)]]),
            '*' => Http::response('', 404),
        ]);

        $this->actingAs($viewer)->get(route('actors.collections', $curator))->assertOk()->assertDontSee('Voci di Donne');
        $this->assertSame($other->id, $existing->fresh()->actor_id);
        $this->assertSame('Original title', $existing->fresh()->name);
        Http::assertSentCount(1);
    }

    public function test_an_invalidation_during_index_refresh_keeps_the_previous_snapshot_until_the_next_view(): void
    {
        $viewer = $this->createFullAccount('viewer');
        $curator = $this->createRemoteActor('filippo');
        $curator->endpoints()->update(['featured_collections' => self::ROOT]);
        $collection = Collection::create([
            'actor_id' => $curator->id, 'remote_uri' => self::URI, 'name' => 'Previous snapshot', 'visibility' => 'public',
        ]);
        Http::fake(function () use ($curator) {
            if (Http::recorded()->isEmpty()) {
                Actor::query()->whereKey($curator->id)->update(['featured_collections_fetched_at' => null]);

                return Http::response(['type' => 'Collection', 'totalItems' => 0]);
            }

            return Http::response(['type' => 'Collection', 'items' => [$this->document($curator)]]);
        });

        $tab = route('actors.collections', $curator);
        $this->actingAs($viewer)->get($tab)->assertOk()->assertSee('Previous snapshot');
        $this->get($tab)->assertOk()->assertSee('Voci di Donne');
        $this->assertSame('Voci di Donne', $collection->fresh()->name);
        Http::assertSentCount(2);
    }

    private function document(Actor $owner): array
    {
        return [
            'id' => self::URI, 'type' => 'FeaturedCollection', 'attributedTo' => $owner->uri,
            'discoverable' => true, 'name' => 'Voci di Donne', 'summaryMap' => ['it' => '<p>Descrizione della raccolta</p>'],
        ];
    }

    private function actorDocument(Actor $fixture, string $uri, string $username): array
    {
        return [
            'id' => $uri, 'type' => 'Person', 'preferredUsername' => $username,
            'name' => ucfirst($username), 'published' => now()->subYear()->toAtomString(),
            'inbox' => $uri.'/inbox',
            'publicKey' => ['id' => $uri.'#main-key', 'owner' => $uri, 'publicKeyPem' => $fixture->key->public_key],
        ];
    }
}

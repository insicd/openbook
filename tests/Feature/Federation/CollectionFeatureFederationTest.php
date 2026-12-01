<?php

namespace Tests\Feature\Federation;

use App\Application\Services\AccountPreferencesUpdater;
use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Notifications\Notification;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Inbox\InboxActivityProcessor;
use App\Federation\Inbox\InboxItem;
use App\Infrastructure\Security\HttpSignatureSigner;
use App\Infrastructure\Security\RsaKeyPairGenerator;
use App\Jobs\Federation\DeliverActivityJob;
use App\Jobs\Federation\ProcessInboxActivityJob;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Concerns\CreatesAccounts;
use Tests\Concerns\CreatesRemoteActors;
use Tests\TestCase;

class CollectionFeatureFederationTest extends TestCase
{
    use CreatesAccounts, CreatesRemoteActors, RefreshDatabase;

    private const AP = ['Accept' => 'application/activity+json'];

    public function test_publication_sends_one_request_and_a_matching_accept_adds_the_authorized_item(): void
    {
        Queue::fake([DeliverActivityJob::class, ProcessInboxActivityJob::class]);
        Http::preventStrayRequests();
        $owner = $this->createFullAccount('curator');
        $remote = $this->createRemoteActor('peer');
        $remote->endpoints()->update(['declares_feature_policy' => true]);
        $other = $this->createRemoteActor('other', 'elsewhere.example');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Reading people', 'visibility' => 'private']);
        $collection->actors()->attach($remote);
        $url = route('collections.show', $collection);
        $patch = route('collections.update', $collection);
        $this->actingAs($owner)->patch($patch, ['visibility' => 'public'])->assertRedirect();
        $this->patch($patch, ['visibility' => 'public'])->assertRedirect();
        $feature = $collection->features()->sole();
        $this->assertSame(CollectionFeature::PENDING, $feature->state);
        Queue::assertPushedTimes(DeliverActivityJob::class, 1);
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['id'] === $feature->request_uri
            && $job->activity['type'] === 'FeatureRequest' && $job->activity['instrument'] === $url
            && $job->activity['object'] === $remote->uri && $job->signingActorId === $owner->actor->id);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('orderedItems', []);

        $follow = Follow::create(['follower_id' => $owner->actor->id, 'following_id' => $remote->id,
            'status' => Follow::STATUS_PENDING, 'requested_at' => now()]);
        $accept = ['type' => 'Accept', 'object' => $feature->request_uri, 'result' => $remote->uri.'/authorization'];
        $this->assertSame(InboxItem::STATUS_IGNORED, $this->process($accept, $other));
        $this->assertSame(InboxItem::STATUS_IGNORED, $this->process(['object' => url('/openbook/activities/collection-feature-requests/unknown')] + $accept, $remote));
        $this->assertSame(InboxItem::STATUS_IGNORED, $this->process(['result' => $other->uri.'/unrelated-stamp'] + $accept, $remote));
        $this->assertSame(Follow::STATUS_PENDING, $follow->fresh()->status);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process($accept, $remote));
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process($accept, $remote));
        $this->assertSame(Follow::STATUS_PENDING, $follow->fresh()->status);
        Queue::assertPushedTimes(DeliverActivityJob::class, 2);
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Add'
            && $job->activity['target'] === $url && $job->activity['object']['featureAuthorization'] === $accept['result']);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('orderedItems.0.featureAuthorization', $accept['result']);

        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->receiveSigned([
            'type' => 'Delete', 'actor' => $remote->uri, 'object' => $accept['result'],
        ], $remote)->status);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('orderedItems', []);
        $this->assertSame(1, $collection->actors()->count());
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Remove'
            && $job->activity['target'] === $url);
        $queuedAdd = Queue::pushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Add')->sole();
        app()->call([$queuedAdd, 'handle']);
        Http::assertNothingSent();

        $remote->endpoints()->update(['declares_feature_policy' => false]);
        $this->delete(route('collections.actors.remove', [$collection, $remote]))->assertRedirect();
        $this->post(route('collections.actors.save', [$collection, $remote]))->assertRedirect();
        $this->get($url, self::AP)->assertOk()->assertJsonPath('orderedItems', []);
        $this->assertSame(CollectionFeature::REVOKED, $feature->fresh()->state);
    }

    public function test_a_response_for_a_removed_profile_does_not_authorize_a_readded_profile(): void
    {
        Queue::fake([DeliverActivityJob::class]);
        $owner = $this->createFullAccount('curator');
        $remote = $this->createRemoteActor('peer');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Profiles', 'visibility' => 'public']);
        $this->actingAs($owner)->post(route('collections.actors.save', [$collection, $remote]))->assertRedirect();
        $old = $collection->features()->sole()->request_uri;
        $this->delete(route('collections.actors.remove', [$collection, $remote]))->assertRedirect();
        $this->post(route('collections.actors.save', [$collection, $remote]))->assertRedirect();
        $this->assertNotSame($old, $collection->features()->sole()->request_uri);
        $this->assertSame(InboxItem::STATUS_IGNORED, $this->process(['type' => 'Accept', 'object' => $old, 'result' => $remote->uri.'/stamp'], $remote));
        $current = $collection->features()->sole();
        $this->assertSame(CollectionFeature::PENDING, $current->state);
        $remote->endpoints()->update(['declares_feature_policy' => false]);
        $url = route('collections.show', $collection);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('orderedItems.0.featuredObject', $remote->uri);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process(['type' => 'Reject', 'object' => $current->request_uri], $remote));
        $this->delete(route('collections.actors.remove', [$collection, $remote]))->assertRedirect();
        $this->post(route('collections.actors.save', [$collection, $remote]))->assertRedirect();
        $this->assertSame(CollectionFeature::REJECTED, $current->fresh()->state);
        $this->get($url, self::AP)->assertOk()->assertJsonPath('orderedItems', []);
    }

    #[TestWith([false], 'while private')]
    #[TestWith([true], 'while waiting for a new authorization')]
    public function test_a_late_revocation_blocks_opt_out_on_republication(bool $requestAgain): void
    {
        Queue::fake([DeliverActivityJob::class, ProcessInboxActivityJob::class]);
        $owner = $this->createFullAccount('curator');
        $remote = $this->createRemoteActor('peer');
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Profiles', 'visibility' => 'public']);
        $this->actingAs($owner)->post(route('collections.actors.save', [$collection, $remote]))->assertRedirect();
        $feature = $collection->features()->sole();
        $grant = $remote->uri.'/authorization';
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process([
            'type' => 'Accept', 'object' => $feature->request_uri, 'result' => $grant,
        ], $remote));

        $patch = route('collections.update', $collection);
        $this->patch($patch, ['visibility' => 'private'])->assertRedirect();
        if ($requestAgain) {
            $this->patch($patch, ['visibility' => 'public'])->assertRedirect();
            $this->assertSame(CollectionFeature::PENDING, $feature->fresh()->state);
        }
        $receipt = $this->receiveSigned(['type' => 'Delete', 'actor' => $remote->uri, 'object' => $grant], $remote);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $receipt->status);
        $remote->endpoints()->update(['declares_feature_policy' => false]);
        $this->patch($patch, ['visibility' => 'public'])->assertRedirect();
        $this->assertSame(CollectionFeature::REVOKED, $feature->fresh()->state);
        $this->get(route('collections.show', $collection), self::AP)->assertOk()->assertJsonPath('orderedItems', []);
    }

    public function test_two_mastodon_rejections_with_the_same_activity_id_reach_their_own_requests(): void
    {
        Queue::fake([DeliverActivityJob::class, ProcessInboxActivityJob::class]);
        $owner = $this->createFullAccount('curator');
        $remote = $this->createRemoteActor('peer');
        $this->actingAs($owner);

        foreach (['First collection', 'Second collection'] as $name) {
            $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => $name, 'visibility' => 'public']);
            $this->post(route('collections.actors.save', [$collection, $remote]))->assertRedirect();
            $feature = $collection->features()->sole();
            $receipt = $this->receiveSigned(['type' => 'Reject', 'id' => $remote->uri.'#rejects/feature_requests/',
                'actor' => $remote->uri, 'object' => $feature->request_uri], $remote);
            $this->assertSame(InboxItem::STATUS_PROCESSED, $receipt->status);
            $this->assertSame(CollectionFeature::REJECTED, $feature->fresh()->state);
        }

        $this->assertDatabaseCount('inbox_items', 2);
    }

    public function test_signed_changes_invalidate_cached_collections_of_the_sender_only(): void
    {
        $remote = $this->createRemoteActor('curator');
        $other = $this->createRemoteActor('other', 'elsewhere.example');
        $index = $remote->uri.'/collections';
        $uri = $index.'/1';
        $remote->endpoints()->update(['featured_collections' => $index]);
        $remote->forceFill(['featured_collections_fetched_at' => now()])->save();
        $collection = Collection::create(['actor_id' => $remote->id, 'name' => 'Cached', 'visibility' => 'public', 'remote_uri' => $uri]);
        $collection->refresh()->forceFill(['refreshed_at' => now()])->save();

        $activity = ['type' => 'Add', 'target' => $uri, 'object' => ['type' => 'FeaturedItem']];
        $this->assertSame(InboxItem::STATUS_IGNORED, $this->process($activity, $other));
        $this->assertNotNull($collection->fresh()->refreshed_at);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process($activity, $remote));
        $this->assertNull($collection->fresh()->refreshed_at);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process(['type' => 'Remove', 'target' => $index, 'object' => $uri], $remote));
        $this->assertNull($remote->fresh()->featured_collections_fetched_at);
    }

    public function test_idless_mastodon_changes_pass_the_signed_inbox_and_refresh_the_cache_again_later(): void
    {
        Queue::fake([ProcessInboxActivityJob::class]);
        Http::preventStrayRequests();
        $remote = $this->createRemoteActor('curator');
        $other = $this->createRemoteActor('other', 'elsewhere.example');
        $index = $remote->uri.'/collections';
        $remote->endpoints()->update(['featured_collections' => $index]);
        $collection = Collection::create(['actor_id' => $remote->id, 'name' => 'Cached', 'visibility' => 'public', 'remote_uri' => $index.'/1']);
        $activity = ['type' => 'Add', 'actor' => $remote->uri, 'target' => $collection->remote_uri,
            'object' => ['id' => $collection->remote_uri.'/items/1', 'type' => 'FeaturedItem', 'featuredObject' => $other->uri]];
        $this->postJson('/inbox', $activity, ['Content-Type' => 'application/activity+json'])->assertUnauthorized();

        $collection->refresh()->forceFill(['refreshed_at' => now()])->save();
        $first = $this->receiveSigned($activity, $remote, includeId: false);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $first->status);
        $this->assertNull($collection->fresh()->refreshed_at);
        $this->receiveSigned($activity, $remote, includeId: false);
        $this->assertDatabaseCount('inbox_items', 1);

        $this->travel(2)->seconds();
        $collection->refresh()->forceFill(['refreshed_at' => now()])->save();
        $this->receiveSigned(['type' => 'Remove'] + $activity, $remote, includeId: false);
        $this->assertNull($collection->fresh()->refreshed_at);
        $this->travel(2)->seconds();
        $collection->refresh()->forceFill(['refreshed_at' => now()])->save();
        $this->receiveSigned($activity, $remote, includeId: false);
        $this->assertNull($collection->fresh()->refreshed_at);
        $this->assertDatabaseCount('inbox_items', 3);

        $collection->refresh()->forceFill(['refreshed_at' => now()])->save();
        $update = ['type' => 'Update', 'actor' => $remote->uri, 'object' => ['type' => 'FeaturedCollection',
            'id' => $collection->remote_uri, 'name' => 'Fresh name', 'summary' => 'Fresh description']];
        $this->assertSame(InboxItem::STATUS_IGNORED, $this->receiveSigned(['actor' => $other->uri] + $update, $other)->status);
        $this->assertNotNull($collection->fresh()->refreshed_at);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->receiveSigned($update, $remote)->status);
        $this->assertNull($collection->fresh()->refreshed_at);
        $this->assertNull($remote->fresh()->featured_collections_fetched_at);
        $this->assertSame('Cached', $collection->fresh()->name);

        $collection->actors()->attach($other->id);
        foreach (['Update', 'Delete'] as $type) {
            $collection->refresh()->forceFill(['refreshed_at' => now()])->save();
            $receipt = $this->receiveSigned(['type' => $type, 'actor' => $remote->uri, 'object' => $collection->remote_uri], $remote);
            $this->assertSame(InboxItem::STATUS_PROCESSED, $receipt->status);
            $this->assertNull($collection->fresh()->refreshed_at);
            $this->assertSame([$other->id], $collection->actors()->pluck('actors.id')->all());
        }
        Http::assertNothingSent();
    }

    public function test_description_updates_are_delivered_to_followers_and_stop_after_the_collection_becomes_private(): void
    {
        Queue::fake([DeliverActivityJob::class]);
        Http::preventStrayRequests();
        $owner = $this->createFullAccount('curator');
        $member = $this->createFullAccount('member');
        $follower = $this->createRemoteActor('reader');
        Follow::create(['follower_id' => $follower->id, 'following_id' => $owner->actor->id,
            'status' => Follow::STATUS_ACCEPTED, 'requested_at' => now(), 'accepted_at' => now()]);
        $collection = Collection::create(['actor_id' => $owner->actor->id, 'name' => 'Profiles', 'visibility' => 'public']);
        $collection->actors()->attach($member->actor);
        $this->actingAs($owner)->patch(route('collections.update', $collection), ['description' => '**Updated**'])->assertRedirect();
        $update = Queue::pushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update')->sole();
        $this->assertSame($follower->endpoints->shared_inbox, $update->inboxUrl);
        $this->assertSame('FeaturedCollection', $update->activity['object']['type']);
        $this->assertStringContainsString('<strong>Updated</strong>', $update->activity['object']['summary']);
        $this->assertCount(1, $update->activity['object']['orderedItems']);
        $this->patch(route('collections.update', $collection), ['description' => '**Updated**'])->assertRedirect();
        $this->assertCount(1, Queue::pushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Update'));
        $this->patch(route('collections.update', $collection), ['description' => '**Latest**'])->assertRedirect();
        Http::fake([$update->inboxUrl => Http::response('', 202)]);
        app()->call([$update, 'handle']);
        Http::assertSent(fn ($request): bool => str_contains($request['object']['summary'], '<strong>Latest</strong>'));
        $this->patch(route('collections.update', $collection), ['visibility' => 'private'])->assertRedirect();
        app()->call([$update, 'handle']);
        Http::assertSentCount(1);
    }

    public function test_temporarily_unavailable_collection_can_be_retried_by_the_inbox_job(): void
    {
        Queue::fake([DeliverActivityJob::class, ProcessInboxActivityJob::class]);
        $remote = $this->createRemoteActor('curator');
        $member = $this->createFullAccount('member');
        $uri = $remote->uri.'/collection';
        Http::fake([$uri => Http::sequence()->push('', 503)->push([
            'id' => $uri, 'type' => 'FeaturedCollection', 'attributedTo' => $remote->uri, 'name' => 'Profiles',
        ])]);
        $item = $this->receiveSigned(['type' => 'FeatureRequest', 'actor' => $remote->uri,
            'object' => $member->actor->activityPubId(), 'instrument' => $uri], $remote, process: false);
        $job = new ProcessInboxActivityJob($item->id);
        try {
            app()->call([$job, 'handle']);
            $this->fail('A temporary response should cause the queue to retry.');
        } catch (\RuntimeException $e) {
            $this->assertSame('Remote featured collection temporarily unavailable.', $e->getMessage());
        }
        $this->assertSame(InboxItem::STATUS_PENDING, $item->fresh()->status);
        app()->call([$job, 'handle']);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $item->fresh()->status);
        $this->assertNull($item->fresh()->error);
        Queue::assertPushedTimes(DeliverActivityJob::class, 1);
    }

    private function receiveSigned(array $activity, Actor $signer, string $path = '/inbox', bool $includeId = true, bool $process = true): InboxItem
    {
        $key = (new RsaKeyPairGenerator)->generate(2048);
        $signer->key()->update(['public_key' => $key->publicKey]);
        if ($includeId) {
            $activity += ['id' => $signer->uri.'/activities/'.Str::uuid()];
        }
        $body = json_encode($activity, JSON_THROW_ON_ERROR);
        $date = now()->toRfc7231String();
        $digest = HttpSignatureSigner::digest($body);
        $signature = (new HttpSignatureSigner)->sign('POST', $path, [
            'host' => parse_url(url('/'), PHP_URL_HOST), 'date' => $date, 'digest' => $digest,
        ], $signer->uri.'#main-key', $key->privateKey, ['(request-target)', 'host', 'date', 'digest']);

        $this->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/activity+json',
            'HTTP_DATE' => $date, 'HTTP_DIGEST' => $digest, 'HTTP_SIGNATURE' => $signature], $body)->assertAccepted();
        $job = Queue::pushed(ProcessInboxActivityJob::class)->last();
        if ($process) {
            app()->call([$job, 'handle']);
        }

        return InboxItem::query()->findOrFail($job->inboxItemId);
    }

    public function test_remote_requests_follow_the_local_discoverability_preference_and_notify_both_outcomes(): void
    {
        Queue::fake([DeliverActivityJob::class, ProcessInboxActivityJob::class]);
        $remote = $this->createRemoteActor('curator');
        $open = $this->createFullAccount('discoverable');
        $closed = $this->createFullAccount('hidden');
        $closed->settings()->update(['discoverable' => false]);
        $uri = $remote->uri.'/collection';
        Http::fake([$uri => Http::response(['id' => $uri, 'type' => 'FeaturedCollection', 'attributedTo' => $remote->uri, 'name' => 'Collected people'])]);

        $acceptRequest = ['type' => 'FeatureRequest', 'object' => $open->actor->activityPubId(), 'instrument' => $uri, 'id' => $uri.'/1'];
        $this->postJson('/inbox', $acceptRequest, ['Content-Type' => 'application/activity+json'])->assertUnauthorized();
        $receipt = $this->receiveSigned($acceptRequest, $remote, '/users/discoverable/inbox');
        $this->assertSame(InboxItem::STATUS_PROCESSED, $receipt->status);
        $this->assertSame($remote->uri, json_decode($receipt->payload, true)['actor']);
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process($acceptRequest, $remote, $open->actor));
        $deniedRequest = ['object' => $closed->actor->activityPubId(), 'id' => $uri.'/2'] + $acceptRequest;
        $this->assertSame(InboxItem::STATUS_PROCESSED, $this->process($deniedRequest, $remote, $closed->actor));
        Http::assertSentCount(2);
        Queue::assertPushedTimes(DeliverActivityJob::class, 2);

        $accepted = CollectionFeature::query()->where('target_id', $open->actor->id)->sole();
        $this->get($accepted->authorization_uri, self::AP)->assertOk()->assertJsonPath('type', 'FeatureAuthorization')
            ->assertJsonPath('interactingObject', $uri)->assertJsonPath('interactionTarget', $open->actor->activityPubId());
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Accept'
            && $job->activity['result'] === $accepted->authorization_uri && $job->signingActorId === $open->actor->id);
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Reject'
            && ! isset($job->activity['result']) && $job->signingActorId === $closed->actor->id);

        $included = Notification::query()->where('recipient_id', $open->id)->sole();
        $declined = Notification::query()->where('recipient_id', $closed->id)->sole();
        $this->assertSame(Notification::TYPE_COLLECTION_INCLUDED, $included->type);
        $this->assertSame(Notification::TYPE_COLLECTION_INCLUSION_DECLINED, $declined->type);
        $this->assertStringContainsString('Collected people', $included->message());
        $this->assertStringContainsString('Collected people', $declined->messageHtml());
        $this->assertStringContainsString(__('openbook.settings.discoverable_label'), $declined->message());

        app(AccountPreferencesUpdater::class)->update($open, ['locale' => 'it', 'discoverable' => false, 'default_post_visibility' => 'public', 'direct_message_policy' => 'everyone']);
        $this->get($accepted->authorization_uri, self::AP)->assertNotFound();
        Queue::assertPushed(DeliverActivityJob::class, fn (DeliverActivityJob $job): bool => $job->activity['type'] === 'Delete'
            && $job->activity['object']['id'] === $accepted->authorization_uri);
        $this->get($open->actor->activityPubId(), self::AP)->assertOk()
            ->assertJsonPath('interactionPolicy.canFeature.automaticApproval', [$open->actor->activityPubId()]);
    }

    private function process(array $activity, Actor $signer, ?Actor $target = null): string
    {
        $activity += ['id' => $signer->uri.'/activities/'.Str::uuid(), 'actor' => $signer->uri];

        return app(InboxActivityProcessor::class)->process(new InboxItem([
            'target_actor_id' => $target?->id,
            'remote_activity_uri' => $activity['id'], 'activity_type' => $activity['type'], 'actor_uri' => $signer->uri,
            'payload' => json_encode($activity, JSON_THROW_ON_ERROR), 'signature_valid' => true,
        ]));
    }
}

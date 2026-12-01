<?php

namespace App\Federation\Collections;

use App\Application\Services\NotificationCreator;
use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Notifications\Notification;
use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Fetch\FederationFetchSigner;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Serialization\CollectionFeatureSerializer as Activities;
use App\Federation\Serialization\ProfileCollectionSerializer;
use App\Federation\Support\ActivityPubUri;
use App\Infrastructure\Security\Http\SafeHttpClient;
use App\Infrastructure\Security\Http\SsrfViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class CollectionFeatureFederation
{
    public function __construct(
        private readonly ActivityDelivery $delivery,
        private readonly NotificationCreator $notifications,
        private readonly ObjectResolver $objects,
        private readonly SafeHttpClient $http,
        private readonly FederationFetchSigner $signer,
    ) {}

    public function publish(Collection $collection, bool $announce = false, ?Actor $addedActor = null): void
    {
        $owner = $collection->actor;
        if ($collection->visibility !== 'public' || $collection->remote_uri !== null || ! ProfileCollectionSerializer::supportsOwner($owner)) {
            return;
        }

        $targets = $collection->actors()->with(['user.settings', 'endpoints'])->get()
            ->filter(ProfileCollectionSerializer::supportsMember(...));
        if ($announce && ($targets->isNotEmpty() || $collection->postsFor(null)->exists())) {
            $this->delivery->deliverToFollowers($owner, Activities::change($owner, 'Add',
                route('profile-collections.index', $owner->preferred_username),
                ProfileCollectionSerializer::serialize($collection, includeItems: false)));
        }
        if ($targets->isEmpty()) {
            return;
        }

        $existing = $collection->features()->whereIn('target_id', $targets->modelKeys())->get()->keyBy('target_id');
        foreach ($targets as $target) {
            $feature = $existing->get($target->id);
            if (CollectionFeature::canPublishReference($target, $feature)) {
                if (! $announce && $target->id === $addedActor?->id) {
                    $this->updateCollection($collection);
                }

                continue;
            }
            $feature ??= $collection->features()->make(['target_id' => $target->id]);
            if ($feature->exists && $feature->state !== CollectionFeature::REMOVED) {
                continue;
            }
            // A revocation of the previous grant may still arrive while the new request is pending.
            $feature->fill([
                'curator_id' => $owner->id,
                'request_uri' => url(Activities::REQUEST_PATH.Str::uuid()),
                'collection_uri' => route('collections.show', $collection),
                'collection_name' => $collection->name,
                'state' => CollectionFeature::PENDING,
            ])->save();
            $feature->setRelation('curator', $owner)->setRelation('target', $target);

            if ($target->isLocal()) {
                $this->answerLocally($feature);
                if ($feature->state === CollectionFeature::ACCEPTED) {
                    $this->broadcastItem($feature, 'Add');
                }
            } else {
                $this->delivery->deliverTo($owner, $target, Activities::request($feature));
            }
        }
    }

    public function unpublish(Collection $collection): void
    {
        if ($collection->remote_uri !== null || ! ProfileCollectionSerializer::supportsOwner($collection->actor)) {
            return;
        }

        $owner = $collection->actor;
        $this->delivery->deliverToFollowers($owner, Activities::change($owner, 'Remove',
            route('profile-collections.index', $owner->preferred_username), route('collections.show', $collection)),
            $collection->actors);
        // Keep grant URIs so late revocations can still be matched while the collection is private.
        $collection->features()->whereIn('state', [CollectionFeature::PENDING, CollectionFeature::ACCEPTED])
            ->update(['state' => CollectionFeature::REMOVED]);
    }

    public function updateCollection(Collection $collection): void
    {
        if ($collection->visibility !== 'public' || $collection->remote_uri !== null
            || ! ProfileCollectionSerializer::supportsOwner($collection->actor)) {
            return;
        }
        $this->delivery->deliverToFollowers($collection->actor, Activities::change($collection->actor, 'Update',
            route('profile-collections.index', $collection->actor->preferred_username),
            ProfileCollectionSerializer::serialize($collection)), $collection->actors);
    }

    public function remove(Collection $collection, Actor $target): bool
    {
        $feature = $collection->features()->where('target_id', $target->id)->lockForUpdate()->first();
        $wasReference = ProfileCollectionSerializer::supportsMember($target)
            && CollectionFeature::canPublishReference($target, $feature);
        if ($feature === null || (! $target->isLocal()
            && in_array($feature->state, [CollectionFeature::REJECTED, CollectionFeature::REVOKED], true))) {
            return $wasReference;
        }
        if ($feature->state === CollectionFeature::ACCEPTED && $collection->visibility === 'public') {
            $this->broadcastItem($feature, 'Remove');
        }
        $feature->update(['state' => CollectionFeature::REMOVED]);

        return $wasReference;
    }

    public function receiveRequest(array $activity, Actor $curator, ?Actor $inboxTarget): bool
    {
        $requestUri = $this->uri($activity['id'] ?? null);
        $collectionUri = $this->uri($activity['instrument'] ?? null);
        $profileUri = $this->uri($activity['object'] ?? null);
        if ($requestUri === null || $collectionUri === null || $profileUri === null
            || ! $this->sameHost($requestUri, $curator->uri) || ! $this->sameHost($collectionUri, $curator->uri)) {
            return false;
        }
        $target = $this->objects->resolveLocalReference($profileUri)['subject'] ?? null;
        if (! $target instanceof Actor || ! ProfileCollectionSerializer::supportsOwner($target)
            || ($inboxTarget !== null && ! $inboxTarget->isApplication() && $inboxTarget->id !== $target->id)) {
            return false;
        }

        $existing = CollectionFeature::query()->where('request_uri', $requestUri)->first();
        if ($existing !== null) {
            return $existing->curator_id === $curator->id && $existing->target_id === $target->id
                && $existing->collection_uri === $collectionUri;
        }

        try {
            $response = $this->http->get($collectionUri, ['Accept' => 'application/activity+json'], $this->signer->resolve());
        } catch (SsrfViolationException) {
            return false;
        }
        if ($response->status === 429 || $response->status >= 500) {
            throw new \RuntimeException('Remote featured collection temporarily unavailable.');
        }
        $document = $response->successful() ? $response->json() : null;
        $name = $document['name'] ?? null;
        $owner = $this->uri($document['attributedTo'] ?? null);
        if (! in_array('FeaturedCollection', (array) ($document['type'] ?? []), true)
            || ($document['id'] ?? null) !== $collectionUri || $owner === null || ! ActivityPubUri::same($owner, $curator->uri)
            || ! is_string($name) || trim($name) === '') {
            return false;
        }

        return DB::transaction(function () use ($requestUri, $collectionUri, $curator, $target, $name): bool {
            $feature = CollectionFeature::query()->firstOrCreate(['request_uri' => $requestUri], [
                'curator_id' => $curator->id, 'target_id' => $target->id, 'collection_uri' => $collectionUri,
                'collection_name' => mb_substr(trim($name), 0, 255), 'state' => CollectionFeature::PENDING,
            ]);
            if ($feature->wasRecentlyCreated) {
                $this->answerLocally($feature);
                $this->delivery->deliverTo($feature->target, $curator, Activities::response($feature));
            }

            return $feature->curator_id === $curator->id && $feature->target_id === $target->id
                && $feature->collection_uri === $collectionUri;
        });
    }

    /** Null leaves other ActivityPub response types to their existing handlers. */
    public function receiveResponse(array $activity, Actor $target, bool $accepted): ?bool
    {
        $object = $activity['object'] ?? null;
        $requestUri = $this->uri($object);
        $ourRequest = $requestUri !== null && Activities::isRequestUri($requestUri);
        $typedRequest = is_array($object) && in_array('FeatureRequest', (array) ($object['type'] ?? []), true);
        if (! $ourRequest && ! $typedRequest) {
            return null;
        }
        if ($requestUri === null) {
            return false;
        }

        return DB::transaction(function () use ($activity, $requestUri, $target, $accepted): bool {
            $feature = CollectionFeature::query()->where('request_uri', $requestUri)
                ->where('target_id', $target->id)->whereNotNull('collection_id')->lockForUpdate()->first();
            if ($feature === null || $feature->request_uri !== $requestUri) {
                return false;
            }
            $published = $this->isPublishedMember($feature);
            if ($accepted && ! $published) {
                return false;
            }
            if ($feature->state !== CollectionFeature::PENDING && ($accepted || $feature->state !== CollectionFeature::REMOVED)) {
                return true;
            }
            $authorization = $accepted ? $this->uri($activity['result'] ?? null) : null;
            if ($accepted && ($authorization === null || ! $this->sameHost($authorization, $target->uri))) {
                return false;
            }

            $wasReference = $published && CollectionFeature::canPublishReference($target, $feature);
            $feature->update([
                'state' => $accepted ? CollectionFeature::ACCEPTED : CollectionFeature::REJECTED,
                'authorization_uri' => $authorization,
            ]);
            if ($accepted) {
                $this->broadcastItem($feature, 'Add');
            } elseif ($wasReference) {
                $this->updateCollection($feature->collection);
            }

            return true;
        });
    }

    public function receiveRevocation(string $uri, Actor $target): bool
    {
        return DB::transaction(function () use ($uri, $target): bool {
            $feature = CollectionFeature::query()->where('target_id', $target->id)
                ->where('authorization_uri', $uri)->whereNotNull('collection_id')->lockForUpdate()->first();
            if ($feature === null || $feature->authorization_uri !== $uri) {
                return false;
            }
            if (in_array($feature->state, [CollectionFeature::ACCEPTED, CollectionFeature::REMOVED, CollectionFeature::PENDING], true)) {
                $this->revoke($feature);
            }

            return true;
        });
    }

    public function revokeLocalGrants(Actor $actor): void
    {
        DB::transaction(function () use ($actor): void {
            CollectionFeature::query()->where('target_id', $actor->id)->where('curator_id', '!=', $actor->id)
                ->where('state', CollectionFeature::ACCEPTED)->lockForUpdate()->get()->each($this->revoke(...));
        });
    }

    public function canServeAuthorization(CollectionFeature $feature): bool
    {
        return $feature->state === CollectionFeature::ACCEPTED
            && ProfileCollectionSerializer::supportsOwner($feature->target)
            && ($feature->curator_id === $feature->target_id || CollectionFeature::allowsInclusion($feature->target))
            && ($feature->collection_id === null || $this->isPublishedMember($feature));
    }

    public function prepareDelivery(array $activity, Actor $curator): ?array
    {
        $type = $activity['type'];
        if ($type === 'FeatureRequest') {
            return $this->permitsRequest($activity['id'], $curator) ? $activity : null;
        }

        $item = $activity['object'];
        if (($item['type'] ?? null) === 'FeaturedItem') {
            return $type === 'Remove' || $this->permitsItem($item, $curator) ? $activity : null;
        }

        $uri = is_array($item) ? $item['id'] : $item;
        $collection = Collection::query()->where('actor_id', $curator->id)->publicFederated()->find(basename($uri));
        if ($type === 'Remove') {
            return $collection === null ? $activity : null;
        }

        if ($collection === null || ! ProfileCollectionSerializer::supportsOwner($curator)) {
            return null;
        }

        $document = ProfileCollectionSerializer::serialize($collection->setRelation('actor', $curator));
        if ($document !== $item) {
            $activity['object'] = $document;
            unset($activity['signature']);
        }

        return $activity;
    }

    private function permitsRequest(string $uri, Actor $curator): bool
    {
        $feature = CollectionFeature::query()->where('request_uri', $uri)->where('curator_id', $curator->id)
            ->where('state', CollectionFeature::PENDING)->first();

        return $feature !== null && $this->isPublishedMember($feature) && $feature->target->isActive()
            && ! $feature->target->isRemotelySuspended()
            && ! CollectionFeature::canPublishReference($feature->target, $feature);
    }

    private function permitsItem(array $item, Actor $curator): bool
    {
        $feature = CollectionFeature::query()->where('authorization_uri', $item['featureAuthorization'])
            ->where('curator_id', $curator->id)->where('state', CollectionFeature::ACCEPTED)->first();

        return $feature !== null && $item['id'] === ProfileCollectionSerializer::itemId($feature)
            && $this->isPublishedMember($feature) && $feature->target->isActive() && ! $feature->target->isRemotelySuspended()
            && (! $feature->target->isLocal() || $this->canServeAuthorization($feature));
    }

    private function answerLocally(CollectionFeature $feature): void
    {
        $target = Actor::query()->lockForUpdate()->findOrFail($feature->target_id);
        $feature->setRelation('target', $target);
        $accepted = $feature->curator_id === $target->id || CollectionFeature::allowsInclusion($target);
        $feature->update([
            'state' => $accepted ? CollectionFeature::ACCEPTED : CollectionFeature::REJECTED,
            'authorization_uri' => $accepted ? route('feature-authorizations.show', Str::uuid()) : null,
        ]);
        $this->notifications->notify($target,
            $accepted ? Notification::TYPE_COLLECTION_INCLUDED : Notification::TYPE_COLLECTION_INCLUSION_DECLINED,
            $feature->curator, $feature);
    }

    private function revoke(CollectionFeature $feature): void
    {
        $wasAccepted = $feature->state === CollectionFeature::ACCEPTED;
        $wasReference = CollectionFeature::canPublishReference($feature->target, $feature);
        $feature->update(['state' => CollectionFeature::REVOKED]);
        if ($feature->collection_id === null) {
            $this->delivery->deliverTo($feature->target, $feature->curator, Activities::revoke($feature));
        } elseif ($this->isPublishedMember($feature)) {
            if ($wasAccepted) {
                $this->broadcastItem($feature, 'Remove');
            } elseif ($wasReference) {
                $this->updateCollection($feature->collection);
            }
        }
    }

    private function broadcastItem(CollectionFeature $feature, string $type): void
    {
        $this->delivery->deliverToFollowers($feature->curator, Activities::change($feature->curator, $type, $feature->collection_uri,
            $type === 'Add' ? ProfileCollectionSerializer::item($feature) : ['id' => ProfileCollectionSerializer::itemId($feature), 'type' => 'FeaturedItem'],
            $feature->target), [$feature->target]);
    }

    private function isPublishedMember(CollectionFeature $feature): bool
    {
        return $feature->collection?->visibility === 'public'
            && ProfileCollectionSerializer::supportsOwner($feature->curator)
            && $feature->collection->actors()->whereKey($feature->target_id)->exists();
    }

    private function uri(mixed $value): ?string
    {
        $value = is_array($value) ? ($value['id'] ?? $value['@id'] ?? null) : $value;

        return is_string($value) && strlen($value) <= 512 && in_array(parse_url($value, PHP_URL_SCHEME), ['https', 'http'], true)
            && filter_var($value, FILTER_VALIDATE_URL) !== false ? $value : null;
    }

    private function sameHost(string $left, string $right): bool
    {
        return strcasecmp((string) parse_url($left, PHP_URL_HOST), (string) parse_url($right, PHP_URL_HOST)) === 0;
    }
}

<?php

namespace App\Federation\Serialization;

use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Posts\PostBodyRenderer;
use App\Federation\Actors\Actor;

final class ProfileCollectionSerializer
{
    public const NS = 'https://w3id.org/fep/7aa9#';

    public const CONTEXT = [
        'FeaturedCollection' => self::NS.'FeaturedCollection',
        'FeaturedItem' => self::NS.'FeaturedItem',
        'FeatureRequest' => self::NS.'FeatureRequest',
        'FeatureAuthorization' => self::NS.'FeatureAuthorization',
        'featuredObject' => ['@id' => self::NS.'featuredObject', '@type' => '@id'],
        'featureAuthorization' => ['@id' => self::NS.'featureAuthorization', '@type' => '@id'],
        'interactingObject' => ['@id' => 'https://gotosocial.org/ns#interactingObject', '@type' => '@id'],
        'interactionTarget' => ['@id' => 'https://gotosocial.org/ns#interactionTarget', '@type' => '@id'],
        'discoverable' => ActorSerializer::MASTODON_NS.'discoverable',
        'sensitive' => 'as:sensitive',
    ];

    public static function supportsOwner(Actor $actor): bool
    {
        return $actor->isLocal() && $actor->isPerson() && $actor->isActive() && $actor->user?->isActive() === true;
    }

    public static function supportsMember(Actor $actor): bool
    {
        return $actor->isActive() && ! $actor->isRemotelySuspended() && ! $actor->isFeed()
            && (! $actor->isLocal() || self::supportsOwner($actor));
    }

    public static function serialize(Collection $collection, bool $includeItems = true): array
    {
        $url = route('collections.show', $collection);
        $items = $includeItems ? [...self::profileItems($collection, $url), ...self::postItems($collection, $url)] : [];

        $document = [
            '@context' => self::context(),
            'id' => $url,
            'url' => $url,
            'type' => 'FeaturedCollection',
            'attributedTo' => $collection->actor->activityPubId(),
            'name' => $collection->name,
            'discoverable' => true,
            'sensitive' => false,
            'published' => $collection->created_at->toAtomString(),
            'updated' => $collection->updated_at->toAtomString(),
            'totalItems' => count($items),
            'orderedItems' => $items,
        ];

        if (filled($collection->description)) {
            $document['summary'] = (string) PostBodyRenderer::renderForFederation($collection->description);
        }

        return $document;
    }

    private static function postItems(Collection $collection, string $url): array
    {
        return $collection->postsFor(null)->get(['posts.id', 'posts.uri'])
            ->map(fn ($post): array => self::reference($url.'#post-'.$post->id, NoteSerializer::postUri($post)))->all();
    }

    private static function profileItems(Collection $collection, string $url): array
    {
        $features = $collection->features()->get()->keyBy('target_id');
        $members = $collection->orderedActors()->with(['endpoints', 'user.settings'])->get();
        $items = [];
        foreach ($members as $member) {
            if (! self::supportsMember($member) || ($member->isLocal()
                && $member->id !== $collection->actor_id && ! CollectionFeature::allowsInclusion($member))) {
                continue;
            }
            $feature = $features->get($member->id);
            if ($feature?->state === CollectionFeature::ACCEPTED && $feature->authorization_uri !== null) {
                $items[] = self::item($feature->setRelation('target', $member));
            } elseif (CollectionFeature::canPublishReference($member, $feature)) {
                $items[] = self::reference($url.'#profile-reference-'.$member->id, $member->activityPubId());
            }
        }

        return $items;
    }

    public static function context(): array
    {
        return ['https://www.w3.org/ns/activitystreams', self::CONTEXT];
    }

    public static function itemId(CollectionFeature $feature): string
    {
        return $feature->collection_uri.'#profile-'.basename($feature->request_uri);
    }

    public static function item(CollectionFeature $feature): array
    {
        return self::reference(self::itemId($feature), $feature->target->activityPubId()) + [
            'featureAuthorization' => $feature->authorization_uri,
            'published' => $feature->created_at->toAtomString(),
        ];
    }

    private static function reference(string $id, string $object): array
    {
        return ['id' => $id, 'type' => 'FeaturedItem', 'featuredObject' => $object];
    }
}

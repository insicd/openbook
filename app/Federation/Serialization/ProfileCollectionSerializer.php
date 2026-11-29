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

    public static function serialize(Collection $collection, bool $includeItems = true): array
    {
        $url = route('collections.show', $collection);
        $items = $includeItems ? [...self::approvedItems($collection), ...self::postItems($collection, $url)] : [];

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
        return $collection->postsFor(null)->get(['posts.id', 'posts.uri'])->map(fn ($post): array => [
            'id' => $url.'#post-'.$post->id,
            'type' => 'FeaturedItem',
            'featuredObject' => NoteSerializer::postUri($post),
        ])->all();
    }

    private static function approvedItems(Collection $collection): array
    {
        $approved = $collection->features()->where('state', CollectionFeature::ACCEPTED)
            ->whereNotNull('authorization_uri')->get()->keyBy('target_id');
        $members = $collection->orderedActors()->whereKey($approved->keys()->all())->with('user.settings')->get();
        $items = [];
        foreach ($members as $member) {
            if (! $member->isActive() || $member->isRemotelySuspended() || $member->isFeed()
                || ($member->isLocal() && (! self::supportsOwner($member)
                    || ($member->id !== $collection->actor_id && ! CollectionFeature::allowsInclusion($member))))) {
                continue;
            }
            $feature = $approved->get($member->id)->setRelation('target', $member);
            $items[] = self::item($feature);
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
        return [
            'id' => self::itemId($feature),
            'type' => 'FeaturedItem',
            'featuredObject' => $feature->target->activityPubId(),
            'featureAuthorization' => $feature->authorization_uri,
            'published' => $feature->created_at->toAtomString(),
        ];
    }
}

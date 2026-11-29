<?php

namespace App\Federation\Serialization;

use App\Domain\Collections\CollectionFeature;
use App\Federation\Actors\Actor;
use App\Federation\Actors\LocalActorUrls;
use Illuminate\Support\Str;

final class CollectionFeatureSerializer
{
    public const REQUEST_PATH = '/activities/collection-feature-requests/';

    public const CHANGE_PATH = '/activities/collection-changes/';

    public const PUBLIC = 'https://www.w3.org/ns/activitystreams#Public';

    public static function isRequestUri(string $uri): bool
    {
        return str_contains((string) parse_url($uri, PHP_URL_PATH), self::REQUEST_PATH);
    }

    public static function request(CollectionFeature $feature): array
    {
        return [
            '@context' => ProfileCollectionSerializer::context(),
            'id' => $feature->request_uri,
            'type' => 'FeatureRequest',
            'actor' => $feature->curator->activityPubId(),
            'object' => $feature->target->activityPubId(),
            'instrument' => $feature->collection_uri,
            'to' => [$feature->target->activityPubId()],
        ];
    }

    public static function response(CollectionFeature $feature): array
    {
        $accepted = $feature->state === CollectionFeature::ACCEPTED;
        $activity = [
            '@context' => ProfileCollectionSerializer::context(),
            'id' => url('/activities/collection-feature-responses/'.$feature->id),
            'type' => $accepted ? 'Accept' : 'Reject',
            'actor' => $feature->target->activityPubId(),
            'object' => $feature->request_uri,
            'to' => [$feature->curator->activityPubId()],
        ];
        if ($accepted) {
            $activity['result'] = $feature->authorization_uri;
        }

        return $activity;
    }

    public static function authorization(CollectionFeature $feature): array
    {
        return [
            '@context' => ProfileCollectionSerializer::context(),
            'id' => $feature->authorization_uri,
            'type' => 'FeatureAuthorization',
            'interactingObject' => $feature->collection_uri,
            'interactionTarget' => $feature->target->activityPubId(),
        ];
    }

    public static function revoke(CollectionFeature $feature): array
    {
        return [
            '@context' => ProfileCollectionSerializer::context(),
            'id' => $feature->authorization_uri.'#delete',
            'type' => 'Delete',
            'actor' => $feature->target->activityPubId(),
            'object' => array_diff_key(self::authorization($feature), ['@context' => true]),
            'to' => [$feature->curator->activityPubId()],
        ];
    }

    public static function change(Actor $curator, string $type, string $target, array|string $object, ?Actor $profile = null): array
    {
        return [
            '@context' => ProfileCollectionSerializer::context(),
            'id' => url(self::CHANGE_PATH.Str::uuid()),
            'type' => $type,
            'actor' => $curator->activityPubId(),
            'object' => $object,
            'target' => $target,
            'to' => [self::PUBLIC],
            'cc' => array_values(array_filter([
                LocalActorUrls::forUsername($curator->preferred_username)['followers'],
                $profile?->activityPubId(),
            ])),
        ];
    }
}

<?php

namespace App\Federation\Serialization;

use App\Domain\Collections\CollectionFeature;
use App\Domain\Feeds\FeedActorIdentity;
use App\Domain\Feeds\FeedActorUrls;
use App\Domain\Posts\PostBodyRenderer;
use App\Federation\Actors\Actor;
use App\Federation\Actors\LocalActorUrls;
use App\Federation\Actors\RelayActorUrls;

/**
 * Traduce un Actor locale nel documento ActivityStreams "Person" (o "Group")
 * restituito dall'endpoint canonico quando negoziato con
 * Accept: application/activity+json.
 *
 * Per gli Actor locali id/inbox/outbox sono sempre ricalcolati da APP_URL
 * (schema "/users/{username}"), cosi' restano coerenti anche se
 * "actor_endpoints" in database e' obsoleto.
 */
final class ActorSerializer
{
    public const MASTODON_NS = 'http://joinmastodon.org/ns#';

    /**
     * @return array<string, mixed>
     */
    public static function serialize(Actor $actor): array
    {
        $actor->loadMissing(['key', 'endpoints', 'user.profile', 'user.settings', 'feedSource']);

        $profile = $actor->user?->profile;

        if ($actor->isLocal() && $actor->isApplication()) {
            $urls = RelayActorUrls::all();
            $id = $urls['uri'];
            $pageUrl = $urls['uri'];
        } elseif ($actor->isFeed()) {
            $actor = app(FeedActorIdentity::class)->ensure($actor);
            $urls = FeedActorUrls::for($actor);
            $id = $urls['uri'];
            $pageUrl = $actor->feedSource?->site_url ?: $urls['profile'];
        } elseif ($actor->isLocal()) {
            $urls = LocalActorUrls::forUsername($actor->preferred_username, $actor->isGroup());
            $id = $urls['uri'];
            $pageUrl = $urls['profile'];
        } else {
            $urls = null;
            $id = $actor->uri;
            $pageUrl = $actor->uri;
        }

        $document = [
            '@context' => [
                'https://www.w3.org/ns/activitystreams',
                'https://w3id.org/security/v1',
                [
                    'toot' => self::MASTODON_NS,
                    'discoverable' => 'toot:discoverable',
                    'indexable' => 'toot:indexable',
                    'manuallyApprovesFollowers' => 'as:manuallyApprovesFollowers',
                    'movedTo' => ['@id' => 'as:movedTo', '@type' => '@id'],
                    'schema' => 'http://schema.org#',
                    'PropertyValue' => 'schema:PropertyValue',
                    'value' => 'schema:value',
                ],
            ],
            'id' => $id,
            'type' => match ($actor->type) {
                Actor::TYPE_GROUP => 'Group',
                Actor::TYPE_APPLICATION => 'Application',
                default => 'Person',
            },
            'preferredUsername' => $actor->preferred_username,
            'name' => $actor->name ?: $actor->preferred_username,
            'summary' => self::renderSummary($profile?->bio ?? $actor->summary),
            'url' => $pageUrl,
            'manuallyApprovesFollowers' => $actor->manually_approves_followers,
            'discoverable' => $actor->isFeed() ? false : self::discoverableFlag($actor),
            'indexable' => $actor->isFeed() ? false : self::indexableFlag($actor),
            'published' => optional($actor->created_at)->toAtomString() ?? now()->toAtomString(),
        ];

        if ($actor->isLocal() && $profile !== null) {
            $document['attachment'] = array_map(
                static fn (array $field): array => ['type' => 'PropertyValue', ...$field],
                ProfileFieldSerializer::links($profile->links ?? []),
            );
        }

        if ($actor->isLocal() && $actor->isPerson()) {
            // An empty list also communicates alias removals to remote caches.
            $document['alsoKnownAs'] = $actor->also_known_as ?? [];
            $actor->loadMissing('movedTo');
            $document['movedTo'] = $actor->movedTo?->uri;
        }

        if (ProfileCollectionSerializer::supportsOwner($actor)) {
            $document['@context'][2]['featuredCollections'] = ['@id' => ProfileCollectionSerializer::NS.'featuredCollections', '@type' => '@id'];
            $document['@context'][2]['interactionPolicy'] = 'https://gotosocial.org/ns#interactionPolicy';
            $document['@context'][2]['automaticApproval'] = ['@id' => 'https://gotosocial.org/ns#automaticApproval', '@type' => '@id'];
            $document['@context'][2]['canFeature'] = ProfileCollectionSerializer::NS.'canFeature';
            $document['featuredCollections'] = route('profile-collections.index', $actor->preferred_username);
            $document['interactionPolicy']['canFeature']['automaticApproval'] = [
                CollectionFeature::allowsInclusion($actor) ? CollectionFeatureSerializer::PUBLIC : $id,
            ];
        }

        if ($urls !== null && ($actor->isFeed() || ($actor->isLocal() && $actor->isApplication()))) {
            $document['inbox'] = $urls['inbox'];
            $document['outbox'] = $urls['outbox'];
            $document['followers'] = $urls['followers'];
            $document['following'] = $urls['following'];
            $document['endpoints'] = [
                'sharedInbox' => $urls['shared_inbox'],
            ];
        } elseif ($urls !== null) {
            $document['inbox'] = $urls['inbox'];
            $document['outbox'] = $urls['outbox'];
            $document['events'] = $urls['events'];
            $document['followers'] = $urls['followers'];
            $document['following'] = $urls['following'];
            $document['endpoints'] = [
                'sharedInbox' => $urls['shared_inbox'],
                'events' => $urls['events'],
            ];
        } else {
            $endpoints = $actor->endpoints;

            if ($endpoints !== null) {
                $document['inbox'] = $endpoints->inbox;
                $document['outbox'] = $endpoints->outbox;
                $document['followers'] = $endpoints->followers;
                $document['following'] = $endpoints->following;

                if (filled($endpoints->shared_inbox)) {
                    $document['endpoints'] = ['sharedInbox' => $endpoints->shared_inbox];
                }
            }
        }

        $avatarUrl = $profile?->avatarUrl() ?: $actor->avatarUrl() ?: $actor->icon_url;

        if (filled($avatarUrl)) {
            $document['icon'] = ['type' => 'Image', 'url' => $avatarUrl];
        }

        $coverUrl = $profile?->coverUrl() ?: $actor->coverUrl() ?: $actor->image_url;

        if (filled($coverUrl)) {
            $document['image'] = ['type' => 'Image', 'url' => $coverUrl];
        }

        if ($actor->key !== null && filled($actor->key->public_key)) {
            $document['publicKey'] = [
                'id' => $id.'#main-key',
                'owner' => $id,
                'publicKeyPem' => $actor->key->public_key,
            ];
        }

        return $document;
    }

    /**
     * Per i Person locali la fonte e' user_settings (il form Impostazioni);
     * sugli Actor remoti e sui Group si usa la colonna in cache.
     */
    private static function discoverableFlag(Actor $actor): bool
    {
        if ($actor->isLocal() && $actor->isPerson() && $actor->user?->settings !== null) {
            return (bool) $actor->user->settings->discoverable;
        }

        return (bool) $actor->discoverable;
    }

    private static function indexableFlag(Actor $actor): bool
    {
        if ($actor->isLocal() && $actor->isPerson() && $actor->user?->settings !== null) {
            return (bool) $actor->user->settings->indexable;
        }

        return (bool) $actor->indexable;
    }

    /**
     * HTML del campo ActivityPub "summary" (bio). Stesso renderer dei post,
     * con a-capo singoli come <br> e paragrafi vuoti come <p> distinti: i
     * client remoti (Mastodon, ecc.) interpretano summary come HTML e
     * ignorano i newline nel testo.
     */
    private static function renderSummary(?string $bio): string
    {
        if (! filled($bio)) {
            return '';
        }

        return (string) PostBodyRenderer::renderForFederation($bio);
    }
}

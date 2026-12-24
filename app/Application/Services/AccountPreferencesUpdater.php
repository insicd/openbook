<?php

namespace App\Application\Services;

use App\Domain\Accounts\User;
use App\Domain\Accounts\UserSetting;
use App\Federation\Collections\CollectionFeatureFederation;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Serialization\ActivitySerializer;

/**
 * Applica le preferenze personali dell'account (lingua, fuso orario, visibilita'
 * predefinita dei nuovi post, approvazione manuale dei follower,
 * discoverable/indexable). "manually_approves_followers", "discoverable" e
 * "indexable" sono duplicati di proposito su {@see Actor}: sono i campi
 * del documento Person federato (Mastodon / FEP-5feb).
 */
final class AccountPreferencesUpdater
{
    public function __construct(
        private readonly ActivityDelivery $delivery,
        private readonly CollectionFeatureFederation $collectionFeatures,
    ) {}

    public function updateLocale(User $user, string $locale): void
    {
        $user->settings()->updateOrCreate([], ['locale' => $locale]);
    }

    /**
     * @param  array{locale: string, timezone?: string|null, default_post_visibility: string, manually_approves_followers?: bool|null, discoverable?: bool|null, indexable?: bool|null, share_photo_exif?: bool, direct_message_policy?: string|null}  $data
     */
    public function update(User $user, array $data): void
    {
        $manuallyApprovesFollowers = (bool) ($data['manually_approves_followers'] ?? false);
        $discoverable = (bool) ($data['discoverable'] ?? false);
        $indexable = (bool) ($data['indexable'] ?? false);
        $wasDiscoverable = (bool) $user->settings->discoverable;

        $user->settings->update([
            'locale' => $data['locale'],
            'timezone' => array_key_exists('timezone', $data) ? $data['timezone'] : $user->settings->timezone,
            'default_post_visibility' => $data['default_post_visibility'],
            'manually_approves_followers' => $manuallyApprovesFollowers,
            'discoverable' => $discoverable,
            'indexable' => $indexable,
            'share_photo_exif' => $data['share_photo_exif'] ?? $user->settings->share_photo_exif ?? false,
            'direct_message_policy' => $data['direct_message_policy']
                ?? $user->settings->direct_message_policy
                ?? UserSetting::DM_POLICY_EVERYONE,
        ]);

        $actor = $user->actor;

        if ($actor === null) {
            return;
        }

        $actorChanged = $actor->manually_approves_followers !== $manuallyApprovesFollowers
            || (bool) $actor->discoverable !== $discoverable
            || (bool) $actor->indexable !== $indexable;

        $actor->update([
            'manually_approves_followers' => $manuallyApprovesFollowers,
            'discoverable' => $discoverable,
            'indexable' => $indexable,
        ]);

        if (! $discoverable && $wasDiscoverable) {
            $this->collectionFeatures->revokeLocalGrants($actor);
        }

        if ($actorChanged) {
            $actor = $actor->fresh(['key', 'endpoints', 'user.profile', 'user.settings']) ?? $actor;
            $this->delivery->deliverToFollowers($actor, ActivitySerializer::updateActor($actor));
        }
    }
}

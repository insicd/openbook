<?php

namespace App\Application\Services;

use App\Domain\Accounts\UserSetting;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Collection;

/**
 * Verifica se un Actor puo' inviare messaggi diretti a un destinatario locale.
 */
final class DirectMessagePolicy
{
    public function __construct(
        private readonly FollowManager $followManager,
    ) {}

    public function canSend(Actor $sender, Actor $recipient): bool
    {
        return $this->allows($sender, $recipient);
    }

    /**
     * @param  Collection<int, Actor>  $recipients
     * @return array<string, bool>
     */
    public function permissions(Actor $sender, Collection $recipients): array
    {
        $recipients->loadMissing('user.settings');
        $recipients->filter(fn (Actor $actor) => $actor->isApplication())->loadMissing('endpoints');
        $followersOnly = $recipients->filter(fn (Actor $actor) => $actor->user?->settings?->direct_message_policy === UserSetting::DM_POLICY_FOLLOWERS);
        $followed = $followersOnly->isEmpty() ? collect() : $sender->followedRelations()
            ->where('status', Follow::STATUS_ACCEPTED)->whereIn('following_id', $followersOnly->modelKeys())
            ->pluck('following_id')->flip();

        return $recipients->mapWithKeys(fn (Actor $actor) => [
            $actor->id => $this->allows($sender, $actor, $followed->has($actor->id)),
        ])->all();
    }

    private function allows(Actor $sender, Actor $recipient, ?bool $following = null): bool
    {
        if (ActorBlocks::between($sender, $recipient) || $recipient->isRemotelySuspended() || $sender->id === $recipient->id) {
            return false;
        }

        if (! $recipient->isLocal()) {
            if (! $sender->isLocal() || ! $sender->isActive() || ! $recipient->isActive()) {
                return false;
            }

            if ($recipient->isPerson()) {
                return true;
            }

            if (! $recipient->isApplication()) {
                return false;
            }

            return filled($recipient->endpoints?->inbox) || filled($recipient->endpoints?->shared_inbox);
        }

        if (! $recipient->isPerson() || ! $recipient->isActive()) {
            return false;
        }

        if (! $sender->isActive()) {
            return false;
        }

        $recipientUser = $recipient->user;

        if ($recipientUser === null) {
            return false;
        }

        $policy = $recipientUser->settings?->direct_message_policy ?? UserSetting::DM_POLICY_EVERYONE;

        return match ($policy) {
            UserSetting::DM_POLICY_NOBODY => false,
            UserSetting::DM_POLICY_FOLLOWERS => $following ?? $this->followManager->isFollowing($sender, $recipient),
            default => true,
        };
    }
}

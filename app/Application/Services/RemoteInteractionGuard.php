<?php

namespace App\Application\Services;

use App\Federation\Actors\Actor;
use Illuminate\Auth\Access\AuthorizationException;

/** Guard new local interactions, including direct submissions outside the UI. */
final class RemoteInteractionGuard
{
    public static function assertAllowed(Actor $initiator, ?Actor ...$targets): void
    {
        if (! $initiator->isLocal()) {
            return;
        }

        foreach ($targets as $target) {
            if (ActorBlocks::between($initiator, $target)) {
                throw new AuthorizationException(__('openbook.blocks.unavailable'));
            }
            if ($target?->isRemotelySuspended()) {
                throw new AuthorizationException(__('openbook.profile.remote_suspended_notice'));
            }
        }
    }
}

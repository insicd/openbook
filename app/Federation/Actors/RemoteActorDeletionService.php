<?php

namespace App\Federation\Actors;

use Illuminate\Support\Facades\DB;

final class RemoteActorDeletionService
{
    public function __construct(private readonly ActorErasure $erasure) {}

    public function delete(Actor $actor): bool
    {
        if ($actor->isLocal()) {
            return false;
        }

        return DB::transaction(function () use ($actor): bool {
            $lockedActor = Actor::query()->lockForUpdate()->find($actor->id);

            if ($lockedActor === null || $lockedActor->isLocal() || $lockedActor->isDeleted()) {
                return false;
            }

            $this->erasure->erase($lockedActor);

            return true;
        });
    }
}

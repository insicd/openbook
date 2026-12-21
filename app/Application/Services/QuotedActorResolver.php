<?php

namespace App\Application\Services;

use App\Federation\Actors\Actor;

/**
 * Profilo da condividere in un messaggio privato: Person attivo (locale o
 * remoto in cache). La scheda web usa la pagina locale, la federazione
 * identifica il profilo tramite il suo URI ActivityPub.
 */
final class QuotedActorResolver
{
    public function resolveForShare(?Actor $viewer, ?string $quotedActorId): ?Actor
    {
        if ($viewer === null || $quotedActorId === null || $quotedActorId === '') {
            return null;
        }

        $actor = Actor::query()
            ->with(['user.profile'])
            ->whereKey($quotedActorId)
            ->first();

        if ($actor === null || ! $actor->isPerson() || ! $actor->isActive() || $actor->isRemotelySuspended()) {
            return null;
        }

        return $actor;
    }
}

<?php

namespace App\Application\Services;

use App\Federation\Actors\Actor;

/**
 * Profilo da condividere in un messaggio privato: Actor attivo (locale o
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

        return ActorBlocks::exclude(Actor::query(), $viewer->id, 'actors.id')->shareableProfile()->with('user.profile')->find($quotedActorId);
    }
}

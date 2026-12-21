<?php

namespace App\Application\Services;

use App\Domain\Events\Event;
use App\Federation\Actors\Actor;

final class QuotedEventResolver
{
    public function resolveForShare(?Actor $viewer, ?string $eventId, ?Actor $recipient = null): ?Event
    {
        if ($viewer === null || $eventId === null || $eventId === '') {
            return null;
        }

        $event = Event::query()
            ->with(['actor.user.profile', 'location', 'media.thumbnail', 'attributions.user.profile'])
            ->whereKey($eventId)
            ->where('status', '!=', Event::STATUS_DELETED)
            ->visibleTo($viewer)
            ->when($recipient, fn ($query) => $query->visibleTo($recipient))
            ->first();

        return $event?->actor?->isRemotelySuspended() ? null : $event;
    }
}

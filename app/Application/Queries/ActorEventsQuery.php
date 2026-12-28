<?php

namespace App\Application\Queries;

use App\Application\Services\PublicWebVisibility;
use App\Domain\Events\Event;
use App\Federation\Actors\Actor;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

final class ActorEventsQuery
{
    public function forActor(Actor $actor, ?Actor $viewer, bool $archive, int $perPage = 18, bool $localOnly = false): Paginator
    {
        // UNION removes duplicates when the author is also credited.
        $ids = DB::table('events')->select('id')->where('actor_id', $actor->id)
            ->union(DB::table('event_attributions')->select('event_id')->where('actor_id', $actor->id));

        return Event::query()
            ->select('events.*')
            ->joinSub($ids, 'profile_events', 'profile_events.id', '=', 'events.id')
            ->with(Event::CARD_RELATIONS)
            ->visibleTo($viewer)
            ->when($localOnly, fn (Builder $query) => app(PublicWebVisibility::class)->constrainContent($query))
            ->forCalendar($archive)
            ->simplePaginate($perPage)
            ->withQueryString();
    }
}

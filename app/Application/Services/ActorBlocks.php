<?php

namespace App\Application\Services;

use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Request-scoped lookup. Keep joins and correlated subqueries out of the timeline streams. */
final class ActorBlocks
{
    /** @var array<string, array{out: array<string, int>, in: array<string, int>}> */
    private array $relations = [];

    /** Serialize changes to follows and blocks in a consistent order. */
    public static function lockPair(Actor $first, Actor $second): void
    {
        Actor::whereKey([$first->id, $second->id])->orderBy('id')->lockForUpdate()->get(['id']);
    }

    public function forget(string $first, string $second): void
    {
        unset($this->relations[$first], $this->relations[$second]);
    }

    private function relations(string $viewer): array
    {
        return $this->relations[$viewer] ??= [
            'out' => DB::table('actor_blocks')->where('blocker_id', $viewer)->pluck('blocked_id')->flip()->all(),
            'in' => DB::table('actor_blocks')->where('blocked_id', $viewer)->pluck('blocker_id')->flip()->all(),
        ];
    }

    public function outgoing(Actor $viewer): Builder
    {
        return Actor::query()->with('user.profile')->select('actors.*')->join('actor_blocks', 'actors.id', '=', 'actor_blocks.blocked_id')
            ->where('actor_blocks.blocker_id', $viewer->id)->orderBy('actors.id');
    }

    /** @return array{blocking: bool, blockedBy: bool} */
    public function state(Actor $viewer, Actor $target): array
    {
        $map = $this->relations($viewer->id);

        return ['blocking' => isset($map['out'][$target->id]), 'blockedBy' => isset($map['in'][$target->id])];
    }

    public static function between(?Actor $viewer, ?Actor $target): bool
    {
        if (! $viewer || ! $target || $viewer->is($target)) {
            return false;
        }
        if (! $viewer->isLocal()) {
            if (! $target->isLocal()) {
                return false;
            }
            [$viewer, $target] = [$target, $viewer];
        }
        $state = app(self::class)->state($viewer, $target);

        return $state['blocking'] || $state['blockedBy'];
    }

    public static function exclude(Builder $query, ?string $viewer, string $column, bool $nullable = false): Builder
    {
        if ($viewer === null) {
            return $query;
        }
        $map = app(self::class)->relations($viewer);
        $ids = $map['out'] + $map['in'];
        if (! $ids) {
            return $query;
        }
        if ($nullable) {
            return $query->where(fn (Builder $nested) => self::exclude($nested, $viewer, $column)->orWhereNull($column));
        }
        // Bound parameter counts even when Home repeats the filter across UNION branches.
        if (count($ids) > 64) {
            return $query->whereNotIn($column, DB::table('actor_blocks')->select('blocked_id')->where('blocker_id', $viewer))
                ->whereNotIn($column, DB::table('actor_blocks')->select('blocker_id')->where('blocked_id', $viewer));
        }

        return $query->whereNotIn($column, array_keys($ids));
    }
}

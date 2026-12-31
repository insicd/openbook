<?php

namespace App\Application\Queries;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

final class RankedSearch
{
    /** The ordered columns must form a unique, non-null key. */
    public static function get(Builder $query, string $rank, array $bindings, array $columns, int $limit, ?string $after, string $cursor): ?Collection
    {
        if ($after !== null) {
            $anchor = (clone $query)->withoutEagerLoads()->where($cursor, $after)
                ->select($columns)->selectRaw("$rank as search_rank", $bindings)->first();
            if ($anchor === null) {
                return null;
            }

            // Compare the same tuple used by ORDER BY, including the match priority.
            $values = array_map(fn (string $column) => $anchor->getRawOriginal(Str::afterLast($column, '.')), $columns);
            $keys = implode(', ', $columns);
            $slots = implode(', ', array_fill(0, count($columns), '?'));
            $query->whereRaw("($rank, $keys) > (?, $slots)", [...$bindings, (int) $anchor->search_rank, ...$values]);
        }

        $query->orderByRaw($rank, $bindings);
        foreach ($columns as $column) {
            $query->orderBy($column);
        }

        return $query->limit($limit)->get();
    }
}

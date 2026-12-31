<?php

namespace App\Application\Queries;

use App\Domain\Collections\Collection;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

final class CollectionPagination
{
    public function collections(Builder $query, mixed $after, int $limit): ?CollectionPage
    {
        return $this->ordered($query, $after, $limit, 'name', descending: false, nullable: false);
    }

    public function recent(Builder $query, mixed $after, int $limit): ?CollectionPage
    {
        return $this->ordered($query, $after, $limit, 'created_at', descending: true, nullable: true);
    }

    public function published(Builder $query, ?string $after, int $limit): ?CollectionPage
    {
        return $this->ordered($query, $after, $limit, 'published_at', descending: true, nullable: false);
    }

    public function conversations(Builder $query, ?string $after, int $limit): ?CollectionPage
    {
        return $this->ordered($query, $after, $limit, 'last_message_at', descending: true, nullable: false);
    }

    public function history(Builder $query, ?string $before, ?string $after, int $limit): ?CollectionPage
    {
        $direction = $after === null ? 'desc' : 'asc';
        $query->orderBy('created_at', $direction)->orderBy('id', $direction);

        return $this->ordered($query, $before ?? $after, $limit, 'created_at',
            descending: $after === null, nullable: false, backwards: $after === null);
    }

    private function ordered(Builder $query, mixed $cursor, int $limit, string $attribute, bool $descending, bool $nullable, bool $backwards = false): ?CollectionPage
    {
        if ($cursor !== null) {
            $model = $query->getModel();
            $key = $model->getQualifiedKeyName();
            $column = $model->qualifyColumn($attribute);
            $anchor = $this->anchor($query, $cursor, [$key, $column]);
            if ($anchor === null) {
                return null;
            }

            $this->seek($query, $column, $key, $anchor->getRawOriginal($attribute), $anchor->getKey(), $descending, $nullable);
        }

        return new CollectionPage($query->limit($limit + 1)->get(), $limit, backwards: $backwards);
    }

    public function members(Collection $collection, BelongsToMany $query, mixed $after, int $limit, ?Closure $visible = null): ?CollectionPage
    {
        if ($after !== null) {
            $columns = $visible === null ? [$query->getRelated()->getQualifiedKeyName()] : null;
            $anchor = $this->anchor($query, $after, $columns);
            if ($anchor === null || ($visible !== null && ! $visible($anchor))) {
                return null;
            }

            [$column, $direction] = $collection->memberOrder();
            $this->seek($query->getQuery(), $query->qualifyPivotColumn($column), $query->getQualifiedRelatedPivotKeyName(),
                $anchor->pivot->getRawOriginal($column), $anchor->id, descending: $direction === 'desc', nullable: true);
        }

        $rows = $visible === null
            ? $query->limit($limit + 1)->get()
            : new Models($query->lazy(100)->filter($visible)->take($limit + 1)->all());

        return new CollectionPage($rows, $limit);
    }

    private function anchor(Builder|BelongsToMany $query, mixed $after, ?array $columns): ?Model
    {
        if (! is_string($after) || ! Str::isUuid($after)) {
            return null;
        }

        $anchor = (clone $query)->whereKey($after)->reorder();
        if ($columns !== null) {
            $anchor->select($columns)->withoutEagerLoads();
        }

        return $anchor->first();
    }

    private function seek(Builder $query, string $column, string $key, mixed $value, string $id, bool $descending, bool $nullable): void
    {
        $operator = $descending ? '<' : '>';
        $query->where(function (Builder $later) use ($column, $key, $value, $id, $operator, $descending, $nullable): void {
            $later->where(fn (Builder $tie) => $tie->where($column, $value)->where($key, $operator, $id));

            // Both MySQL and SQLite sort NULL first in ASC and last in DESC.
            if ($value === null) {
                if (! $descending) {
                    $later->orWhereNotNull($column);
                }
            } else {
                $later->orWhere($column, $operator, $value);
                if ($descending && $nullable) {
                    $later->orWhereNull($column);
                }
            }
        });
    }
}

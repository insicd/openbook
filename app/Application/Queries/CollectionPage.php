<?php

namespace App\Application\Queries;

use Illuminate\Database\Eloquent\Collection;

final class CollectionPage
{
    public readonly Collection $items;

    private readonly ?string $nextCursor;

    public function __construct(Collection $rows, int $limit, string $cursorField = 'id', private readonly bool $backwards = false)
    {
        $items = $rows->take($limit);
        $this->nextCursor = $rows->count() > $limit ? $items->last()->getAttribute($cursorField) : null;
        $this->items = ($backwards ? $items->reverse() : $items)->values();
    }

    public function hasMore(): bool
    {
        return $this->nextCursor !== null;
    }

    public function nextUrl(string $url, array $query = []): ?string
    {
        return $this->nextCursor === null
            ? null
            : $url.'?'.http_build_query([...$query, ($this->backwards ? 'before' : 'after') => $this->nextCursor]);
    }
}

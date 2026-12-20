<?php

namespace App\Application\Queries;

use Illuminate\Database\Eloquent\Collection;

final class CollectionPage
{
    public readonly Collection $items;

    private readonly ?string $nextAfter;

    public function __construct(Collection $rows, int $limit, string $cursorField = 'id')
    {
        $this->items = $rows->take($limit)->values();
        $this->nextAfter = $rows->count() > $limit ? $this->items->last()->getAttribute($cursorField) : null;
    }

    public function nextUrl(string $url, array $query = []): ?string
    {
        return $this->nextAfter === null
            ? null
            : $url.'?'.http_build_query([...$query, 'after' => $this->nextAfter]);
    }
}

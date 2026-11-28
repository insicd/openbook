<?php

namespace App\Jobs\Federation;

use App\Domain\Collections\Collection;
use App\Federation\Resolution\ObjectResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

final class ResolveCollectionActorJob implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $collectionId,
        public readonly string $refreshedAt,
        public readonly string $uri,
        public readonly int $position,
    ) {
        $this->onQueue('inbox');
    }

    public function handle(ObjectResolver $resolver): void
    {
        if (! $this->snapshot()->exists()) {
            return;
        }

        $actor = $resolver->resolveActor($this->uri);
        if ($actor === null) {
            return;
        }

        DB::transaction(function () use ($actor): void {
            // Refreshes and other jobs may have changed this snapshot during the fetch.
            $collection = $this->snapshot()->lockForUpdate()->first();
            if ($collection === null) {
                return;
            }

            $current = $collection->actors()->newPivotStatementForId($actor->id)->value('position');
            if ($current === null || $this->position < (int) $current) {
                $collection->actors()->syncWithoutDetaching([$actor->id => ['position' => $this->position]]);
            }
        });
    }

    private function snapshot(): Builder
    {
        return Collection::query()->whereKey($this->collectionId)->whereNotNull('remote_uri')
            ->where('refreshed_at', $this->refreshedAt);
    }
}

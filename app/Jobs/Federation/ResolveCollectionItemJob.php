<?php

namespace App\Jobs\Federation;

use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Collections\RemoteCollectionItemResolver;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

/** Handles jobs enqueued before collection members were resolved during the request. */
class ResolveCollectionItemJob implements ShouldQueue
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

    public function handle(RemoteCollectionItemResolver $resolver): void
    {
        if (! $this->snapshot()->exists()) {
            return;
        }

        $item = $resolver->resolve($this->uri);
        if ($item === null || ($item instanceof Post && (! $item->isPublished() || $item->visibility !== Post::VISIBILITY_PUBLIC))) {
            return;
        }

        DB::transaction(function () use ($item): void {
            // Refreshes and other jobs may have changed this snapshot during the fetch.
            $collection = $this->snapshot()->lockForUpdate()->first();
            if ($collection === null) {
                return;
            }

            $relation = $item instanceof Actor ? $collection->actors() : $collection->posts();
            $current = $relation->newPivotStatementForId($item->id)->value('position');
            if ($current === null || $this->position < (int) $current) {
                $relation->syncWithoutDetaching([$item->id => ['position' => $this->position]]);
            }
        });
    }

    private function snapshot(): Builder
    {
        return Collection::query()->whereKey($this->collectionId)->whereNotNull('remote_uri')
            ->where('refreshed_at', $this->refreshedAt);
    }
}

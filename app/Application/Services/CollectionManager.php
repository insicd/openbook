<?php

namespace App\Application\Services;

use App\Application\Queries\CollectionPage;
use App\Application\Queries\CollectionPagination;
use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Collections\CollectionFeatureFederation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

final class CollectionManager
{
    public function __construct(
        private readonly CollectionFeatureFederation $federation,
        private readonly CollectionPagination $pagination,
    ) {}

    public function canCollectActor(Actor $actor): bool
    {
        if (! $actor->isActive() || $actor->isRemotelySuspended()) {
            return false;
        }

        if (! $actor->isLocal()) {
            return true;
        }

        return match ($actor->type) {
            Actor::TYPE_PERSON => $actor->user?->isActive() === true,
            Actor::TYPE_GROUP => $actor->community?->is_private === false,
            Actor::TYPE_FEED => true,
            default => false,
        };
    }

    public function hasSavedActor(Actor $owner, Actor $actor): bool
    {
        return Collection::query()->where('actor_id', $owner->id)
            ->whereHas('actors', fn ($query) => $query->whereKey($actor->id))->exists();
    }

    /** @return Models<int, Actor> */
    public function actorsFor(Collection $collection, ?Actor $viewer, bool $localOnly): Models
    {
        return $this->actorsQuery($collection, $viewer, $localOnly)->get()
            ->filter(fn (Actor $actor): bool => $this->showsActor($collection, $viewer, $actor));
    }

    public function actorsPage(Collection $collection, Actor $viewer, ?string $after, int $limit): ?CollectionPage
    {
        return $this->pagination->members($collection, $this->actorsQuery($collection, $viewer, false), $after, $limit,
            fn (Actor $actor): bool => $this->showsActor($collection, $viewer, $actor));
    }

    private function actorsQuery(Collection $collection, ?Actor $viewer, bool $localOnly): BelongsToMany
    {
        $actors = $collection->orderedActors()->with(['user.profile', 'user.settings', 'community'])
            ->when($localOnly, fn ($query) => $query->where('actors.is_local', true));

        if ($viewer !== null) {
            $actors->with(['followerRelations' => fn ($query) => $query->where('follower_id', $viewer->id)]);
        }

        return $actors;
    }

    private function showsActor(Collection $collection, ?Actor $viewer, Actor $actor): bool
    {
        return $this->canCollectActor($actor)
            && (! $actor->isLocal() || ! $actor->isPerson() || $collection->isOwnedBy($viewer)
                || $actor->id === $collection->actor_id || CollectionFeature::allowsInclusion($actor));
    }

    /** @return Models<int, Collection> */
    public function pickerCollections(Actor $owner, Post|Actor $item): Models
    {
        return $this->pickerQuery($owner, $item)->get();
    }

    /** @return Builder<Collection> */
    public function pickerQuery(Actor $owner, Post|Actor $item): Builder
    {
        $this->ensureReadableItem($owner, $item);

        return Collection::query()->orderedForOwner($owner)
            ->withExists([$this->relationName($item).' as contains_item' => fn ($query) => $query->whereKey($item->id)]);
    }

    public function create(Actor $owner, array $attributes, Post|Actor|null $item = null): Collection
    {
        if ($item !== null) {
            $this->ensureReadableItem($owner, $item);
        }

        return DB::transaction(function () use ($owner, $attributes, $item): Collection {
            $collection = Collection::query()->create(['actor_id' => $owner->id, ...$attributes]);
            if ($item !== null) {
                $this->items($collection, $item)->attach($item->id);
            }
            if ($item !== null && $this->isFederated($collection)) {
                $this->federation->publish($collection, announce: true);
            }

            return $collection;
        });
    }

    public function update(Actor $owner, Collection $collection, array $attributes): void
    {
        abort_unless($collection->isEditableBy($owner), 403);
        DB::transaction(function () use ($collection, $attributes): void {
            $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
            $wasFederated = $this->isFederated($collection);
            $collection->update($attributes);
            $metadataChanged = $collection->wasChanged(['name', 'description']);
            if ($this->isFederated($collection)) {
                $this->federation->publish($collection, announce: ! $wasFederated);
                if ($wasFederated && $metadataChanged) {
                    $this->federation->updateCollection($collection);
                }
            } elseif ($wasFederated) {
                $this->federation->unpublish($collection);
            }
        });
    }

    public function save(Actor $owner, Collection $collection, Post|Actor $item): void
    {
        abort_unless($collection->isEditableBy($owner), 403);
        $this->ensureReadableItem($owner, $item);
        DB::transaction(function () use ($collection, $item): void {
            $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
            $wasFederated = $this->isFederated($collection);
            if (! $this->attach($collection, $item) || $collection->visibility !== 'public') {
                return;
            }
            if ($item instanceof Actor) {
                $this->federation->publish($collection, announce: ! $wasFederated, addedActor: $item);
            } elseif ($collection->postsFor(null)->whereKey($item->id)->exists()) {
                if ($wasFederated) {
                    $this->federation->updateCollection($collection);
                } else {
                    $this->federation->publish($collection, announce: true);
                }
            }
        });
    }

    private function attach(Collection $collection, Post|Actor $item): bool
    {
        $relation = $this->items($collection, $item);
        // The composite primary key keeps retries from creating duplicate entries.
        $now = now();

        return $relation->newPivotStatement()->insertOrIgnore([
            $relation->getForeignPivotKeyName() => $collection->id,
            $relation->getRelatedPivotKeyName() => $item->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]) === 1;
    }

    public function remove(Actor $owner, Collection $collection, Post|Actor $item): void
    {
        abort_unless($collection->isEditableBy($owner), 403);
        DB::transaction(function () use ($collection, $item): void {
            $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
            $wasFederated = $this->isFederated($collection);
            $removedReference = $item instanceof Actor && $this->federation->remove($collection, $item);
            if ($this->items($collection, $item)->detach($item->id) === 0 || ! $wasFederated) {
                return;
            }
            if (! $this->isFederated($collection)) {
                $this->federation->unpublish($collection);
            } elseif ($item instanceof Post || $removedReference) {
                $this->federation->updateCollection($collection);
            }
        });
    }

    private function isFederated(Collection $collection): bool
    {
        return $collection->visibility === 'public' && $collection->remote_uri === null
            && Collection::query()->publicFederated()->whereKey($collection->id)->exists();
    }

    private function ensureReadableItem(Actor $viewer, Post|Actor $item): void
    {
        if ($item instanceof Actor) {
            abort_unless($this->canCollectActor($item), 404);

            return;
        }

        abort_unless(Post::query()->whereKey($item->id)->availableInCollections($viewer)->exists(), 404);
    }

    private function items(Collection $collection, Post|Actor $item): BelongsToMany
    {
        return $collection->{$this->relationName($item)}();
    }

    private function relationName(Post|Actor $item): string
    {
        return $item instanceof Actor ? 'actors' : 'posts';
    }
}

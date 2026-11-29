<?php

namespace App\Application\Services;

use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Collections\CollectionFeatureFederation;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

final class CollectionManager
{
    public function __construct(private readonly CollectionFeatureFederation $federation) {}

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
        $actors = $collection->orderedActors()->with(['user.profile', 'user.settings', 'community'])
            ->when($localOnly, fn ($query) => $query->where('actors.is_local', true));

        if ($viewer !== null) {
            $actors->with(['followerRelations' => fn ($query) => $query->where('follower_id', $viewer->id)]);
        }

        return $actors->get()->filter(fn (Actor $actor): bool => $this->canCollectActor($actor)
            && (! $actor->isLocal() || ! $actor->isPerson() || $collection->isOwnedBy($viewer)
                || $actor->id === $collection->actor_id || CollectionFeature::allowsInclusion($actor)));
    }

    /** @return Models<int, Collection> */
    public function pickerCollections(Actor $owner, Post|Actor $item): Models
    {
        $this->ensureReadableItem($owner, $item);

        return Collection::query()->orderedForOwner($owner)
            ->withExists([$this->relationName($item).' as contains_item' => fn ($query) => $query->whereKey($item->id)])
            ->get();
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
            if ($item instanceof Actor && $collection->visibility === 'public') {
                $this->federation->publish($collection, announce: true);
            }

            return $collection;
        });
    }

    public function update(Actor $owner, Collection $collection, array $attributes): void
    {
        abort_unless($collection->isOwnedBy($owner), 403);
        DB::transaction(function () use ($collection, $attributes): void {
            $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
            $wasPublic = $collection->visibility === 'public';
            $collection->update($attributes);
            $metadataChanged = $collection->wasChanged(['name', 'description']);
            if ($collection->visibility === 'public') {
                $this->federation->publish($collection, announce: ! $wasPublic);
                if ($wasPublic && $metadataChanged) {
                    $this->federation->updateMetadata($collection);
                }
            } elseif ($wasPublic) {
                $this->federation->unpublish($collection);
            }
        });
    }

    public function save(Actor $owner, Collection $collection, Post|Actor $item): void
    {
        abort_unless($collection->isOwnedBy($owner), 403);
        $this->ensureReadableItem($owner, $item);
        if ($item instanceof Actor) {
            DB::transaction(function () use ($collection, $item): void {
                $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
                $firstProfile = ! $collection->actors()->exists();
                $this->attach($collection, $item);
                $this->federation->publish($collection, announce: $firstProfile);
            });

            return;
        }
        $this->attach($collection, $item);
    }

    private function attach(Collection $collection, Post|Actor $item): void
    {
        $relation = $this->items($collection, $item);
        // The composite primary key keeps retries from creating duplicate entries.
        $now = now();
        $relation->newPivotStatement()->insertOrIgnore([
            $relation->getForeignPivotKeyName() => $collection->id,
            $relation->getRelatedPivotKeyName() => $item->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function remove(Actor $owner, Collection $collection, Post|Actor $item): void
    {
        abort_unless($collection->isOwnedBy($owner), 403);
        if ($item instanceof Actor) {
            DB::transaction(function () use ($collection, $item): void {
                $collection = Collection::query()->lockForUpdate()->findOrFail($collection->id);
                $this->federation->remove($collection, $item);
                $collection->actors()->detach($item->id);
                if ($collection->visibility === 'public' && ! $collection->actors()->exists()) {
                    $this->federation->unpublish($collection);
                }
            });

            return;
        }
        $this->items($collection, $item)->detach($item->id);
    }

    private function ensureReadableItem(Actor $viewer, Post|Actor $item): void
    {
        if ($item instanceof Actor) {
            abort_unless($this->canCollectActor($item), 404);

            return;
        }

        abort_unless(Post::query()->whereKey($item->id)
            ->where('status', Post::STATUS_PUBLISHED)->excludingPrivateMessages()->visibleTo($viewer)->exists(), 404);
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

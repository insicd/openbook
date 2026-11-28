<?php

namespace App\Application\Services;

use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Collection as Models;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Facades\DB;

final class CollectionManager
{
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
        $actors = $collection->actors()->with(['user.profile', 'community'])
            ->when($localOnly, fn ($query) => $query->where('actors.is_local', true));

        if ($collection->remote_uri !== null) {
            $actors->orderByPivot('position')->orderByPivot('actor_id');
        } else {
            $actors->orderByPivot('created_at', 'desc')->orderByPivot('actor_id', 'desc');
        }

        if ($viewer !== null) {
            $actors->with(['followerRelations' => fn ($query) => $query->where('follower_id', $viewer->id)]);
        }

        return $actors->get()->filter($this->canCollectActor(...));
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

            return $collection;
        });
    }

    public function save(Actor $owner, Collection $collection, Post|Actor $item): void
    {
        abort_unless($collection->isOwnedBy($owner), 403);
        $this->ensureReadableItem($owner, $item);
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

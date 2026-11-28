<?php

namespace App\Application\Services;

use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Support\Facades\DB;

final class CollectionManager
{
    public function ensureReadablePost(Actor $viewer, Post $post): void
    {
        abort_unless(Post::query()->whereKey($post->id)
            ->where('status', Post::STATUS_PUBLISHED)->excludingPrivateMessages()->visibleTo($viewer)->exists(), 404);
    }

    public function create(Actor $owner, array $attributes, ?Post $post = null): Collection
    {
        if ($post !== null) {
            $this->ensureReadablePost($owner, $post);
        }

        return DB::transaction(function () use ($owner, $attributes, $post): Collection {
            $collection = Collection::query()->create(['actor_id' => $owner->id, ...$attributes]);
            if ($post !== null) {
                $collection->posts()->attach($post->id);
            }

            return $collection;
        });
    }

    public function save(Actor $owner, Collection $collection, Post $post): void
    {
        abort_unless($collection->isOwnedBy($owner), 403);
        $this->ensureReadablePost($owner, $post);
        // The composite primary key keeps retries from creating duplicate entries.
        $now = now();
        $collection->posts()->newPivotStatement()->insertOrIgnore([
            'collection_id' => $collection->id, 'post_id' => $post->id,
            'created_at' => $now, 'updated_at' => $now,
        ]);
    }

    public function remove(Actor $owner, Collection $collection, Post $post): void
    {
        abort_unless($collection->isOwnedBy($owner), 403);
        $collection->posts()->detach($post->id);
    }
}

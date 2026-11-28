<?php

namespace App\Application\Queries;

use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

final class ActorFeaturedPostsQuery
{
    public function hasVisiblePosts(Actor $actor, ?Actor $viewer): bool
    {
        $ids = $actor->featured_post_ids ?? [];

        return $ids !== [] && $this->visiblePosts($actor, $viewer, $ids)->exists();
    }

    /** @return Collection<int, Post> */
    public function forActor(Actor $actor, ?Actor $viewer): Collection
    {
        $ids = $actor->featured_post_ids ?? [];
        if ($ids === []) {
            return collect();
        }

        $posts = $this->visiblePosts($actor, $viewer, $ids)->with(Post::CARD_RELATIONS)->get()->keyBy('id');
        $ordered = collect($ids)->map(fn (string $id) => $posts->get($id))->filter()->values();
        Post::annotateViewerState($ordered, $viewer);

        return $ordered;
    }

    /** @param list<string> $ids */
    private function visiblePosts(Actor $actor, ?Actor $viewer, array $ids): Builder
    {
        return Post::query()
            ->whereKey($ids)
            ->where('actor_id', $actor->id)
            ->where('status', Post::STATUS_PUBLISHED)
            ->whereIn('visibility', [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED])
            ->excludingPrivateMessages()
            ->visibleTo($viewer);
    }
}

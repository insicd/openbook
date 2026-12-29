<?php

namespace App\Application\Queries;

use App\Domain\Posts\Hashtag;
use App\Federation\Actors\Actor;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class HashtagQuery
{
    public function followed(Actor $viewer, ?string $after, int $limit): ?CollectionPage
    {
        $query = $viewer->followedHashtags();
        if ($after !== null) {
            if (! (clone $query)->where('hashtags.name', $after)->exists()) {
                return null;
            }
            $query->where('hashtags.name', '>', $after);
        }

        $rows = $query->orderBy('hashtags.name')->limit($limit + 1)->get();

        return new CollectionPage($rows, $limit, 'name');
    }

    /** @param Collection<int, Hashtag> $tags */
    public function annotateFollowState(Collection $tags, Actor $viewer): void
    {
        if ($tags->isEmpty()) {
            return;
        }

        $followed = DB::table('hashtag_follows')
            ->where('actor_id', $viewer->id)
            ->whereIn('hashtag_id', $tags->pluck('id'))
            ->pluck('hashtag_id')->flip();

        foreach ($tags as $tag) {
            $tag->setAttribute('viewer_follows', $followed->has($tag->id));
        }
    }
}

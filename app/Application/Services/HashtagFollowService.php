<?php

namespace App\Application\Services;

use App\Domain\Posts\Hashtag;
use App\Federation\Actors\Actor;
use Illuminate\Database\UniqueConstraintViolationException;

final class HashtagFollowService
{
    public function isFollowing(Actor $actor, string $name): bool
    {
        return $actor->followedHashtags()->where('hashtags.name', $name)->exists();
    }

    /** Returns true only when this call created the local preference. */
    public function follow(Actor $actor, string $name): bool
    {
        $hashtag = Hashtag::query()->firstOrCreate(['name' => $name]);

        try {
            $actor->followedHashtags()->attach($hashtag->id);
        } catch (UniqueConstraintViolationException) {
            // The actor/tag pair is unique, including for concurrent requests.
            return false;
        }

        return true;
    }

    public function unfollow(Actor $actor, string $name): void
    {
        $id = Hashtag::query()->where('name', $name)->value('id');
        if ($id !== null) {
            $actor->followedHashtags()->detach($id);
        }
    }
}

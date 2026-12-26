<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

trait ResolvesRestPostContent
{
    private function visiblePost(Request $request, string $postId, bool $lock = false): Post
    {
        abort_unless(Str::isUuid($postId), 404);
        $query = Post::query()->whereKey($postId)->availableTo($request->user()->actor);
        $post = ($lock ? $query->lockForUpdate() : $query)->first();
        abort_if($post === null, 404);

        return $post;
    }

    private function comment(Post $post, string $commentId, ?Request $owner = null): Comment
    {
        abort_unless(Str::isUuid($commentId), 404);
        $query = Comment::query()->where('post_id', $post->id)->whereKey($commentId)->where('status', Comment::STATUS_PUBLISHED);
        if ($owner !== null) {
            $query->where('actor_id', $owner->user()->actor->id)->lockForUpdate();
        }
        $comment = $query->with('actor')->first();
        abort_if($comment === null, 404);
        if ($owner !== null) {
            abort_if($comment->isRemote() || ! $comment->actor->isLocal(), 403);
        }

        return $comment;
    }
}

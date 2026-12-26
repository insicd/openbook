<?php

namespace App\Http\Controllers\Concerns;

use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use Illuminate\Database\Eloquent\Builder;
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

    private function publishedComments(Post $post): Builder
    {
        return Comment::query()->where('post_id', $post->id)->where('status', Comment::STATUS_PUBLISHED);
    }

    private function comment(Request $request, Post $post, string $commentId, bool $owned = false): Comment
    {
        abort_unless(Str::isUuid($commentId), 404);
        $query = $this->publishedComments($post)->whereKey($commentId);
        if ($owned) {
            $query->where('actor_id', $request->user()->actor->id)->lockForUpdate();
        }
        $comment = $query->with('actor')->first();
        abort_if($comment === null, 404);
        if ($owned) {
            abort_if($comment->isRemote() || ! $comment->actor->isLocal(), 403);
        }

        return $comment;
    }
}

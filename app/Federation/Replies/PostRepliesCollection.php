<?php

namespace App\Federation\Replies;

use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Serialization\CollectionSerializer;
use App\Federation\Serialization\NoteSerializer;

final class PostRepliesCollection
{
    public const PAGE_SIZE = 20;

    public static function summary(Post $post): array
    {
        $id = route('posts.replies', $post);

        return CollectionSerializer::collection($id, $post->comments_count, self::pageUrl($id, 1));
    }

    public static function page(Post $post, int $page): array
    {
        $id = route('posts.replies', $post);
        $comments = Comment::query()->where('post_id', $post->id)->where('status', Comment::STATUS_PUBLISHED)
            ->orderByDesc('created_at')->orderByDesc('id')
            ->offset(($page - 1) * self::PAGE_SIZE)->limit(self::PAGE_SIZE + 1)
            ->get(['id', 'uri']);

        return CollectionSerializer::page(
            self::pageUrl($id, $page),
            $id,
            $comments->take(self::PAGE_SIZE)->map(NoteSerializer::commentUri(...))->all(),
            $comments->count() > self::PAGE_SIZE ? self::pageUrl($id, $page + 1) : null,
            $page > 1 ? self::pageUrl($id, $page - 1) : null,
        );
    }

    private static function pageUrl(string $id, int $page): string
    {
        return $id.'?page='.$page;
    }
}

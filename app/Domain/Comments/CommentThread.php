<?php

namespace App\Domain\Comments;

use App\Domain\Events\EventComment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Support\Collection;

/**
 * Albero dei commenti di un post: una query, raggruppamento per padre.
 * La profondita' visiva (un solo livello di indentazione) e' decisa in
 * vista: qui si conserva l'accoppiamento padre/figlio completo.
 */
final class CommentThread
{
    /**
     * @return Collection<int, Comment>
     */
    public static function forPost(Post $post, ?Actor $viewer): Collection
    {
        $comments = Comment::query()
            ->where('post_id', $post->id)
            ->with(['actor.user.profile', 'media.variants', 'mentions.actor'])
            ->orderBy('created_at')
            ->get();

        Comment::annotateViewerState($comments, $viewer);

        return $comments;
    }

    /**
     * @template T of Comment|EventComment
     *
     * @param  Collection<int, T>  $comments
     * @return list<array{comment: T, children: list<mixed>}>
     */
    public static function tree(Collection $comments): array
    {
        // Resolve parents only inside this thread, including hidden nodes.
        $byId = $comments->keyBy('id');
        $byParent = $comments->groupBy(function (Comment|EventComment $comment) use ($byId) {
            $id = $comment instanceof Comment ? $comment->parent_comment_id : $comment->parent_event_comment_id;
            $parent = $byId->get($id);
            $comment->setRelation('parent', $parent);

            return $parent?->id ?? 'root';
        });

        $build = function (string $parentKey) use (&$build, $byParent): array {
            return $byParent->get($parentKey, collect())
                ->map(fn (Comment|EventComment $comment) => [
                    'comment' => $comment,
                    'children' => $build($comment->id),
                ])
                ->all();
        };

        return $build('root');
    }

    /**
     * @param  list<array{comment: Comment, children: list<mixed>}>  $tree
     * @return array{comment: Comment, children: list<mixed>}|null
     */
    public static function findNode(array $tree, string $commentId): ?array
    {
        foreach ($tree as $node) {
            if ($node['comment']->id === $commentId) {
                return $node;
            }

            $found = self::findNode($node['children'], $commentId);

            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /**
     * Catena dei padri pubblicati, dal piu' vicino al post al diretto.
     *
     * @param  Collection<string, Comment>  $byId
     * @return list<Comment>
     */
    public static function publishedAncestors(Comment $comment, Collection $byId): array
    {
        $chain = [];
        $currentId = $comment->parent_comment_id;
        $guard = 0;

        while ($currentId !== null && $guard < 50) {
            $guard++;
            $parent = $byId->get($currentId);

            if ($parent === null) {
                break;
            }

            if ($parent->isPublished()) {
                array_unshift($chain, $parent);
            }

            $currentId = $parent->parent_comment_id;
        }

        return $chain;
    }
}

<?php

namespace App\Application\Queries;

use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Infrastructure\Media\Media;
use Illuminate\Contracts\Pagination\Paginator;

/** Foto e video dei post visibili sul profilo, una sola volta per allegato. */
final class ActorMediaQuery
{
    public function forActor(Actor $actor, ?Actor $viewer, int $perPage = 0): Paginator
    {
        $perPage = $perPage > 0 ? $perPage : max(1, (int) config('openbook.profile.photos_per_page', 36));

        $visiblePosts = fn ($query) => $query->where('posts.actor_id', $actor->id)->availableTo($viewer);

        // A shared file takes its date and link from the latest visible post.
        $latest = $visiblePosts(Post::query())
            ->join('post_attachments', 'post_attachments.post_id', '=', 'posts.id')
            ->groupBy('post_attachments.media_id')
            ->select('post_attachments.media_id')
            ->selectRaw('MAX(posts.published_at) as latest_at');

        return Media::query()
            ->select('media.*')
            ->joinSub($latest, 'gallery', 'gallery.media_id', '=', 'media.id')
            ->where('media.mime_type', 'not like', 'audio/%')
            ->with([
                'variants',
                'posts' => fn ($query) => $visiblePosts($query)->select('posts.id')
                    ->orderByDesc('posts.published_at')->orderByDesc('posts.id'),
            ])
            ->orderByDesc('gallery.latest_at')
            ->orderByDesc('media.id')
            ->simplePaginate($perPage)
            ->withQueryString();
    }
}

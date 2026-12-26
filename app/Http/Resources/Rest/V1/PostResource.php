<?php

namespace App\Http\Resources\Rest\V1;

use App\Application\Services\ActorBlocks;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Serialization\NoteSerializer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PostResource extends JsonResource
{
    public const RELATIONS = [Post::GENERATOR_LABEL, 'actor.user.profile', 'actor.community.actor', 'hashtags', 'location', 'media.variants'];

    public static $wrap = null;

    private bool $timelineContext = false;

    private bool $useShareSort = true;

    /** @param iterable<Post> $posts */
    public static function prepare(iterable $posts, Actor $viewer): void
    {
        $posts = collect($posts);
        $ids = $posts->pluck('quoted_post_id')->filter()->unique();
        if ($ids->isNotEmpty()) {
            $quotes = ActorBlocks::exclude(Post::query(), $viewer->id, 'posts.actor_id')->whereKey($ids->all())->with(['actor', 'community'])->get()
                ->filter->isQuotable()->loadMissing(self::RELATIONS)->keyBy('id');
            foreach ($posts as $post) {
                $post->setRelation('visibleQuotedPost', $quotes->get($post->quoted_post_id));
            }
            $posts = $posts->concat($quotes);
        }
        Post::annotateViewerState($posts, $viewer);
    }

    public function withTimelineContext(bool $useShareSort = true): self
    {
        $this->timelineContext = true;
        $this->useShareSort = $useShareSort;

        return $this;
    }

    public function toArray(Request $request): array
    {
        $post = $this->resource;
        $warning = $post->effectiveContentWarning();
        $data = [
            'postId' => $post->id,
            'postUri' => NoteSerializer::postUri($post),
            'postAuthor' => (new PersonReferenceResource($post->actor))->resolve($request),
            'postContent' => $post->body,
            'postCW' => $post->sensitive || $warning !== null,
            'postVisibility' => $post->visibility,
            'postPublishedAt' => $post->published_at->toISOString(),
            'postAttributes' => ['postLocation' => $post->location === null ? null : (new LocationResource($post->location))->resolve($request)],
            'postCounters' => [
                'postLikesCount' => $post->likes_count,
                'postCommentsCount' => $post->comments_count,
                'postAnnouncesCount' => $post->announces_count,
            ],
            'postMyInteractions' => [
                'postLiked' => (bool) $post->liked_by_viewer,
                'postAnnounced' => (bool) $post->announced_by_viewer,
                'postDirectAnnounced' => (bool) $post->direct_announced_by_viewer,
                'postBookmarked' => (bool) $post->collected_by_viewer,
            ],
        ];
        foreach (['postName' => $post->title, 'postSourceUri' => $post->source_uri,
            'postLanguage' => $post->language, 'postCWText' => $warning] as $key => $value) {
            if (filled($value)) {
                $data[$key] = $value;
            }
        }
        $generator = array_filter([
            'name' => $post->generator?->software,
            'platform' => $post->generator?->platform,
        ], 'filled');
        if ($generator !== []) {
            $data['postGenerator'] = $generator;
        }
        if ($post->edited_at !== null) {
            $data['postEditedAt'] = $post->edited_at->toISOString();
        }
        if (! empty($post->custom_emojis)) {
            $data['postCustomEmojis'] = (object) $post->custom_emojis;
        }
        if ($post->media->isNotEmpty()) {
            $data['postAttachments'] = MediaResource::collection($post->media)->resolve($request);
        }
        $quoted = $post->getRelations()['visibleQuotedPost'] ?? null;
        if ($quoted !== null) {
            $data['postQuotedPost'] = (new self($quoted))->resolve($request);
        }
        if ($this->timelineContext) {
            $sortAt = $this->useShareSort ? ($post->shared_at ?? $post->published_at) : $post->published_at;
            $data['postTimelineAt'] = $sortAt->toISOString();
        }
        if ($post->shared_at !== null) {
            $sharer = $post->sharedBy ?? ($post->shared_by_actor_id === $post->actor_id ? $post->actor : null);
            if ($sharer !== null) {
                $data['postAnnounce'] = [
                    'announceAuthor' => (new PersonReferenceResource($sharer))->resolve($request),
                    'announcePublishedAt' => $post->shared_at->toISOString(),
                ];
            }
        }

        return $data;
    }
}

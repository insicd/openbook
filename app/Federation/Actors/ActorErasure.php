<?php

namespace App\Federation\Actors;

use App\Application\Services\HashtagStats;
use App\Domain\Collections\Collection;
use App\Domain\Comments\Comment;
use App\Domain\Events\EventComment;
use App\Domain\Events\EventParticipation;
use App\Domain\Posts\Mention;
use App\Domain\Posts\Post;
use App\Domain\Reactions\Announce;
use App\Domain\Reactions\Like;
use App\Domain\SocialGraph\Follow;
use App\Federation\Inbox\RemoteEventDeletionService;
use App\Infrastructure\Media\Media;
use Illuminate\Support\Facades\DB;

/** Shared cleanup. The caller must own the transaction and the actor lock. */
final class ActorErasure
{
    public function __construct(private readonly RemoteEventDeletionService $eventDeletion) {}

    public function erase(Actor $actor, bool $pendingDelete = false): void
    {
        $authoredPostIds = Post::query()
            ->select('id')
            ->where('actor_id', $actor->id);
        $this->updateCounters($actor);
        $this->eventDeletion->deleteActorEvents($actor);

        app(HashtagStats::class)->deletingActor($actor->id);

        DB::table('polls')->whereIn('post_id', clone $authoredPostIds)->delete();
        DB::table('post_hashtags')->whereIn('post_id', clone $authoredPostIds)->delete();
        DB::table('post_generators')->whereIn('post_id', clone $authoredPostIds)->delete();
        DB::table('post_locations')->whereIn('post_id', clone $authoredPostIds)->delete();
        foreach ([new Post, new Comment, new EventComment] as $content) {
            Mention::query()->where('mentionable_type', $content->getMorphClass())
                ->whereIn('mentionable_id', $content->newQuery()->select('id')->where('actor_id', $actor->id))
                ->delete();
        }

        Post::query()->where('actor_id', $actor->id)->update([
            'uri' => null,
            'title' => null,
            'source_uri' => null,
            'remote_video' => null,
            'custom_emojis' => null,
            'quoted_post_id' => null,
            'quoted_actor_id' => null,
            'quoted_event_id' => null,
            'quoted_hashtag_id' => null,
            'sensitive' => false,
            'content_warning' => null,
            'body' => '',
            'language' => null,
            'status' => Post::STATUS_DELETED,
        ]);

        Comment::query()->where('actor_id', $actor->id)->update([
            'uri' => null,
            'body' => '',
            'custom_emojis' => null,
            'language' => null,
            'status' => Comment::STATUS_DELETED,
        ]);

        EventComment::query()->where('actor_id', $actor->id)->update([
            'uri' => null,
            'body' => '',
            'custom_emojis' => null,
            'status' => EventComment::STATUS_DELETED,
            'edited_at' => now(),
        ]);

        Media::query()->where('actor_id', $actor->id)->delete();
        Like::query()->where('actor_id', $actor->id)->delete();
        Announce::query()->where('actor_id', $actor->id)->delete();
        Follow::query()
            ->where('follower_id', $actor->id)
            ->orWhere('following_id', $actor->id)
            ->delete();
        DB::table('remote_collection_members')
            ->where('actor_id', $actor->id)
            ->orWhere('member_actor_id', $actor->id)
            ->delete();

        if (! $pendingDelete) {
            $actor->key()->delete();
        }
        $actor->endpoints()->delete();
        Collection::query()->where('actor_id', $actor->id)->delete();

        $tombstoneId = $actor->id;
        $actor->forceFill([
            'preferred_username' => 'deleted-'.$tombstoneId,
            'domain' => 'deleted.invalid',
            'uri' => $actor->isLocal()
                ? LocalActorUrls::deletedUri($actor->preferred_username)
                : 'urn:openbook:deleted-actor:'.$tombstoneId,
            'links' => null,
            'also_known_as' => null,
            'moved_to_actor_id' => null,
            'featured_post_ids' => null,
            'name' => null,
            'summary' => null,
            'custom_emojis' => null,
            'icon_url' => null,
            'image_url' => null,
            'manually_approves_followers' => false,
            'discoverable' => false,
            'indexable' => false,
            'status' => $pendingDelete ? Actor::STATUS_PENDING_DELETE : Actor::STATUS_DELETED,
            'last_fetched_at' => null,
            'posts_fetched_at' => null,
            'published_at' => null,
            'followers_count' => null,
            'following_count' => null,
            'collections_fetched_at' => null,
            'featured_collections_fetched_at' => null,
            'deleted_at' => now(),
        ])->save();
    }

    private function updateCounters(Actor $actor): void
    {
        foreach (['post' => 'posts', 'comment' => 'comments', 'event' => 'events', 'event_comment' => 'event_comments'] as $type => $table) {
            $liked = DB::table('likes')->select('likeable_id')->where('actor_id', $actor->id)->where('likeable_type', $type);
            DB::table($table)->whereIn('id', $liked)->where('likes_count', '>', 0)->decrement('likes_count');
        }

        $shared = DB::table('announces')->select('post_id')->where('actor_id', $actor->id);
        DB::table('posts')->whereIn('id', $shared)->where('announces_count', '>', 0)->decrement('announces_count');
        $groups = DB::table('follows')->select('following_id')->where('follower_id', $actor->id)->where('status', Follow::STATUS_ACCEPTED);
        DB::table('communities')->whereIn('actor_id', $groups)->where('members_count', '>', 0)->decrement('members_count');
        $events = DB::table('event_participations')->select('event_id')->where('actor_id', $actor->id)->where('status', EventParticipation::STATUS_ACCEPTED);
        DB::table('events')->whereIn('id', $events)->where('participant_count', '>', 0)->decrement('participant_count');

        // Multiple comments can belong to the same parent. Batch targets with equal deltas.
        foreach ([
            ['comments', 'post_id', 'posts', 'comments_count'],
            ['comments', 'parent_comment_id', 'comments', 'replies_count'],
            ['posts', 'community_id', 'communities', 'posts_count'],
        ] as [$source, $key, $table, $counter]) {
            $counts = DB::table($source)->where('actor_id', $actor->id)->where('status', 'published')
                ->whereNotNull($key)->groupBy($key)->selectRaw("$key, count(*) as total")->get();
            foreach ($counts->groupBy('total') as $delta => $rows) {
                foreach ($rows->pluck($key)->chunk(500) as $ids) {
                    DB::table($table)->whereIn('id', $ids)->update([
                        $counter => DB::raw("CASE WHEN $counter >= $delta THEN $counter - $delta ELSE 0 END"),
                    ]);
                }
            }
        }
    }
}

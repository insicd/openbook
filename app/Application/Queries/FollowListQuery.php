<?php

namespace App\Application\Queries;

use App\Domain\Posts\Hashtag;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\SocialGraph\RemoteCollectionMember;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Condivide i filtri tra Web e REST e pagina gli elenchi Web di follower e seguiti.
 */
final class FollowListQuery
{
    /** @return Builder<Follow> */
    private function followersQuery(Actor $actor): Builder
    {
        return Follow::query()
            ->where('following_id', $actor->id)
            ->where('status', Follow::STATUS_ACCEPTED);
    }

    /** @return Builder<Follow> */
    private function followingQuery(Actor $actor): Builder
    {
        return Follow::query()
            ->where('follower_id', $actor->id)
            ->where('status', Follow::STATUS_ACCEPTED);
    }

    /** @return Builder<RemoteCollectionMember> */
    private function remoteMembersQuery(Actor $actor, string $type): Builder
    {
        $collection = $type === 'followers'
            ? RemoteCollectionMember::COLLECTION_FOLLOWERS
            : RemoteCollectionMember::COLLECTION_FOLLOWING;

        return RemoteCollectionMember::query()
            ->where('actor_id', $actor->id)
            ->where('collection', $collection)
            ->whereNotNull('member_actor_id');
    }

    /**
     * Identificativi noti, senza ordine o paginazione e senza fetch remoti.
     *
     * @return Builder<Follow>
     */
    public function memberIdsQuery(Actor $actor, bool $followers): Builder
    {
        $members = $followers
            ? $this->followersQuery($actor)->select('follower_id as actor_id')
            : $this->followingQuery($actor)->select('following_id as actor_id');

        if (! $actor->isLocal()) {
            // UNION evita duplicati tra grafo locale e collection remota in cache.
            $members->union($this->remoteMembersQuery($actor, $followers ? 'followers' : 'following')
                ->select('member_actor_id as actor_id'));
        }

        return $members;
    }

    /**
     * @return Paginator<int, Actor>
     */
    public function followers(Actor $actor, int $perPage = 0): Paginator
    {
        $perPage = $perPage > 0 ? $perPage : (int) config('openbook.feed.per_page');

        return $this->followersQuery($actor)
            ->select('follower_id')
            ->with('follower.user.profile')
            ->orderByDesc('accepted_at')
            ->orderByDesc('follower_id')
            ->simplePaginate($perPage)
            ->through(fn (Follow $follow) => $follow->follower);
    }

    /**
     * @return Paginator<int, Actor|Hashtag>
     */
    public function following(Actor $actor, int $perPage = 0, bool $includeHashtags = false): Paginator
    {
        $perPage = $perPage > 0 ? $perPage : (int) config('openbook.feed.per_page');

        if ($includeHashtags) {
            return $this->followingWithHashtags($actor, $perPage);
        }

        return $this->followingQuery($actor)
            ->select('following_id')
            ->with('following.user.profile')
            ->orderByDesc('accepted_at')
            ->orderByDesc('id')
            ->simplePaginate($perPage)
            ->through(fn (Follow $follow) => $follow->following);
    }

    /**
     * Mescola Actor e hashtag prima della paginazione, mantenendo privati i
     * tag seguiti: il chiamante abilita questo percorso solo per il proprietario.
     *
     * @return Paginator<int, Actor|Hashtag>
     */
    private function followingWithHashtags(Actor $actor, int $perPage): Paginator
    {
        $actorFollows = $this->followingQuery($actor)
            ->selectRaw("'actor' as item_type, following_id as item_id, accepted_at as followed_at")
            ->toBase();

        $hashtagFollows = DB::table('hashtag_follows')
            ->where('actor_id', $actor->id)
            ->selectRaw("'hashtag' as item_type, hashtag_id as item_id, created_at as followed_at");

        $paginator = DB::query()
            ->fromSub($actorFollows->unionAll($hashtagFollows), 'followed_items')
            ->orderByDesc('followed_at')
            ->orderByDesc('item_id')
            ->orderBy('item_type')
            ->simplePaginate($perPage);

        $rows = $paginator->getCollection();
        $actors = Actor::query()
            ->with('user.profile')
            ->findMany($rows->where('item_type', 'actor')->pluck('item_id'))
            ->keyBy('id');
        $hashtags = Hashtag::query()
            ->findMany($rows->where('item_type', 'hashtag')->pluck('item_id'))
            ->keyBy('id');

        $items = $rows
            ->map(fn ($row) => $row->item_type === 'actor'
                ? $actors->get($row->item_id)
                : $hashtags->get($row->item_id))
            ->filter()
            ->values();

        /** @var Paginator<int, Actor|Hashtag> $paginator */
        $paginator->setCollection($items);

        return $paginator;
    }

    /**
     * Campione della collection remota gia' in cache (prima pagina).
     * Esclude chi e' gia' nel grafo locale, per non duplicare le righe.
     *
     * @return Collection<int, Actor>
     */
    public function remotePreview(Actor $actor, string $type): Collection
    {
        $known = $type === 'followers'
            ? $this->followersQuery($actor)->whereColumn('follower_id', 'remote_collection_members.member_actor_id')
            : $this->followingQuery($actor)->whereColumn('following_id', 'remote_collection_members.member_actor_id');

        return $this->remoteMembersQuery($actor, $type)
            ->whereNotExists($known->selectRaw('1')->toBase())
            ->with('member.user.profile')
            ->orderBy('position')
            ->get()
            ->map(fn (RemoteCollectionMember $row) => $row->member)
            ->filter()
            ->values();
    }

    public function remotePreviewIncomplete(Actor $owner, string $type, int $previewSize, Paginator $page): bool
    {
        $total = $type === 'followers' ? $owner->followers_count : $owner->following_count;
        if ($previewSize === 0 || $total === null) {
            return false;
        }

        // simplePaginate ha già letto una riga in più se esiste una pagina successiva.
        $known = $previewSize + ($page->lastItem() ?? 0) + (int) $page->hasMorePages();
        if ($total <= $known) {
            return false;
        }

        // Una pagina vuota oltre la prima non permette di dedurre il totale locale.
        if (! $page->hasMorePages() && ($page->onFirstPage() || $page->isNotEmpty())) {
            return true;
        }

        $local = $type === 'followers' ? $this->followersQuery($owner) : $this->followingQuery($owner);

        return $total > $previewSize + $local->count();
    }
}

<?php

namespace App\Http\Controllers;

use App\Application\Queries\ActorActivityQuery;
use App\Application\Queries\ActorEventsQuery;
use App\Application\Queries\ActorFeaturedPostsQuery;
use App\Application\Queries\ActorMediaQuery;
use App\Application\Queries\CollectionPagination;
use App\Application\Queries\FeedCursor;
use App\Application\Queries\FeedPage;
use App\Application\Queries\FeedQuery;
use App\Application\Queries\FollowListQuery;
use App\Application\Services\CollectionManager;
use App\Application\Services\FollowManager;
use App\Application\Services\QuotedActorResolver;
use App\Domain\Collections\Collection;
use App\Domain\Feeds\FeedImporter;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Collections\RemoteProfileCollections;
use App\Federation\Outbox\RemoteFeaturedPostsFetcher;
use App\Federation\Outbox\RemoteOutboxFetcher;
use App\Federation\SocialGraph\RemoteFollowCollectionsFetcher;
use App\Http\Controllers\Concerns\RendersFollowLists;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Pagina profilo per un Actor *remoto* in cache locale o per un contatto
 * RSS/Atom. A differenza di "/@{username}" (identificatore canonico degli
 * Actor Person/Group locali) questa e' una pagina di comodo per
 * l'interfaccia. Il documento ActivityPub di un feed vive su "/feeds/{id}".
 */
class ActorProfileController extends Controller
{
    use RendersFollowLists;

    public function __construct(
        private readonly FeedQuery $feedQuery,
        private readonly ActorMediaQuery $mediaQuery,
        private readonly ActorActivityQuery $activityQuery,
        private readonly ActorEventsQuery $eventsQuery,
        private readonly FollowManager $followManager,
        private readonly FollowListQuery $followListQuery,
        private readonly RemoteOutboxFetcher $outboxFetcher,
        private readonly RemoteFollowCollectionsFetcher $collectionsFetcher,
        private readonly FeedImporter $feedImporter,
        private readonly QuotedActorResolver $quotedActorResolver,
        private readonly RemoteActorResolver $actorResolver,
        private readonly RemoteFeaturedPostsFetcher $featuredFetcher,
        private readonly ActorFeaturedPostsQuery $featuredQuery,
        private readonly RemoteProfileCollections $profileCollections,
        private readonly CollectionManager $collectionManager,
        private readonly CollectionPagination $collectionPagination,
    ) {}

    public function show(Actor $actor, Request $request): View|RedirectResponse
    {
        return $this->renderRemoteProfile($actor, 'posts', $request);
    }

    public function featured(Actor $actor, Request $request): View|RedirectResponse
    {
        return $this->renderRemoteProfile($actor, 'featured', $request);
    }

    public function photos(Actor $actor, Request $request): View|RedirectResponse
    {
        return $this->renderRemoteProfile($actor, 'photos', $request);
    }

    public function activity(Actor $actor, Request $request): View|RedirectResponse
    {
        return $this->renderRemoteProfile($actor, 'activity', $request);
    }

    public function collections(Actor $actor, Request $request): View|RedirectResponse
    {
        return $this->renderRemoteProfile($actor, 'collections', $request);
    }

    public function collection(Actor $actor, Collection $collection, Request $request): View|RedirectResponse
    {
        abort_unless(! $actor->isLocal() && $collection->actor_id === $actor->id, 404);
        $collection->setRelation('actor', $actor);
        abort_unless($collection->isAvailable(), 404);

        return $this->renderRemoteProfile($actor, 'collections', $request, $collection);
    }

    public function events(Actor $actor, Request $request): View|RedirectResponse
    {
        return $this->renderRemoteProfile($actor, 'events', $request);
    }

    public function followers(Actor $actor): View|RedirectResponse
    {
        if ($actor->isLocal()) {
            return redirect()->route('profile.followers', $actor->preferred_username);
        }

        return $this->renderRemoteFollowList($actor, 'followers');
    }

    public function following(Actor $actor): View|RedirectResponse
    {
        if ($actor->isLocal()) {
            return redirect()->route('profile.following', $actor->preferred_username);
        }

        return $this->renderRemoteFollowList($actor, 'following');
    }

    /**
     * Condividi un Actor remoto in un messaggio privato. Il destinatario
     * riceve la pagina locale /attori/{id} (con pulsante Segui), non l'URI
     * ActivityPub del server di origine.
     */
    public function shareToUser(Actor $actor): RedirectResponse
    {
        if ($actor->isLocal()) {
            abort_unless($actor->user !== null, 404);

            return redirect()->route('profiles.share_to_user', $actor->user);
        }

        $viewer = auth()->user()->actor;

        abort_unless($this->quotedActorResolver->resolveForShare($viewer, $actor->id) !== null, 404);

        return redirect()->route('messages.index', ['share' => $actor->id]);
    }

    private function renderRemoteProfile(Actor $actor, string $activeTab, Request $request, ?Collection $collection = null): View|RedirectResponse
    {
        if ($actor->isLocal()) {
            $route = match ($activeTab) {
                'photos' => 'profile.photos',
                'collections' => 'profile.collections',
                'events' => 'profile.events',
                'activity' => 'profile.activity',
                default => 'profile.show',
            };

            return redirect()->route($route, $actor->preferred_username);
        }

        if ($activeTab === 'activity' && ($actor->isGroup() || $actor->isFeed())) {
            return redirect()->route('actors.show', $actor);
        }

        if ($collection !== null) {
            $collection = $this->profileCollections->refreshDetail($collection);
            abort_if($collection === null, 404);
        } elseif ($activeTab === 'collections') {
            $this->profileCollections->refreshIndex($actor);
        } else {
            $actor = $this->refreshProfile($actor, $activeTab);
        }

        $actor = $collection?->actor ?? $actor->fresh() ?? $actor;
        $actor->loadMissing('feedSource');

        $viewerActor = auth()->user()?->actor;

        $followersCount = $actor->followers_count
            ?? Follow::query()->where('following_id', $actor->id)->where('status', Follow::STATUS_ACCEPTED)->count();
        $followingCount = $actor->following_count
            ?? Follow::query()->where('follower_id', $actor->id)->where('status', Follow::STATUS_ACCEPTED)->count();

        $isFollowing = false;
        $hasPendingRequest = false;
        $autoAnnounce = false;
        $notify = false;

        if ($viewerActor !== null) {
            $isFollowing = $this->followManager->isFollowing($viewerActor, $actor);
            $hasPendingRequest = $this->followManager->hasPendingRequest($viewerActor, $actor);
            $autoAnnounce = $isFollowing && $this->followManager->autoAnnounces($viewerActor, $actor);
            $notify = $isFollowing && $actor->isGroup() && $this->followManager->notifies($viewerActor, $actor);
        }

        $posts = null;
        $media = null;
        $activity = null;
        $events = null;
        $collections = null;
        $collectedActors = null;
        $eventsArchive = $request->boolean('archivio');
        $featuredPosts = $activeTab === 'featured' ? $this->featuredQuery->forActor($actor, $viewerActor) : null;
        $hasFeaturedPosts = $featuredPosts?->isNotEmpty() ?? $this->featuredQuery->hasVisiblePosts($actor, $viewerActor);

        if ($featuredPosts !== null) {
            $posts = new FeedPage($featuredPosts, null);
        } elseif ($activeTab === 'collections') {
            abort_unless(Collection::supportsOwner($actor), 404);
            if ($collection === null) {
                $query = Collection::query()->orderedForOwner($actor)->visibleTo($viewerActor);
                $collections = $this->collectionPagination->collections($query, $request->query('after'), 20);
                abort_if($collections === null, 422);
            } else {
                $collectedActors = $this->collectionManager->actorsFor($collection, $viewerActor, localOnly: false);
                $query = $collection->postsFor($viewerActor)->with(Post::CARD_RELATIONS);
                $page = $this->collectionPagination->members($collection, $query, $request->query('after'), 20);
                abort_if($page === null, 422);
                $posts = new FeedPage($page->items, $page->nextUrl($request->url()));
                Post::annotateViewerState($posts->getCollection(), $viewerActor);
            }
        } elseif ($activeTab === 'photos') {
            $media = $this->mediaQuery->forActor($actor, $viewerActor);
        } elseif ($activeTab === 'activity') {
            $activity = $this->activityQuery->forActor($actor, $viewerActor, $request);
        } elseif ($activeTab === 'events') {
            $events = $this->eventsQuery->forActor($actor, $viewerActor, $eventsArchive);
        } else {
            $posts = $this->feedQuery->forProfile($actor, $viewerActor, FeedCursor::fromRequest($request));
            Post::annotateViewerState($posts->getCollection(), $viewerActor);
        }

        return view('actors.show', [
            'profileActor' => $actor,
            'activeTab' => $activeTab,
            'posts' => $posts,
            'hasFeaturedPosts' => $hasFeaturedPosts,
            'media' => $media,
            'activity' => $activity,
            'events' => $events,
            'collections' => $collections,
            'collection' => $collection,
            'collectedActors' => $collectedActors,
            'eventsArchive' => $eventsArchive,
            'followersCount' => $followersCount,
            'followingCount' => $followingCount,
            'isFollowing' => $isFollowing,
            'hasPendingRequest' => $hasPendingRequest,
            'autoAnnounce' => $autoAnnounce,
            'notify' => $notify,
            'emptyPostsMessage' => $activeTab === 'featured' ? __('openbook.profile.no_featured_posts') : $this->emptyPostsMessage($actor, $isFollowing, $hasPendingRequest),
        ]);
    }

    private function refreshProfile(Actor $actor, string $activeTab): Actor
    {
        if (! $actor->isFeed() && $actor->isActive()) {
            try {
                $actor = $this->actorResolver->resolveByUri($actor->uri) ?? $actor;
            } catch (\Throwable $exception) {
                report($exception);
            }
        }

        $actor->loadMissing('feedSource');

        try {
            if ($actor->isFeed()) {
                if ($activeTab === 'posts' || $activeTab === 'activity') {
                    $this->feedImporter->import($actor);
                }
            } else {
                $this->outboxFetcher->fetchRecentContent($actor);
            }
        } catch (\Throwable $exception) {
            report($exception);
        }

        try {
            $this->collectionsFetcher->refreshIfStale($actor);
        } catch (\Throwable $exception) {
            report($exception);
        }

        try {
            $this->featuredFetcher->refreshIfStale($actor);
        } catch (\Throwable $exception) {
            report($exception);
        }

        return $actor;
    }

    private function emptyPostsMessage(Actor $actor, bool $isFollowing, bool $hasPendingRequest): string
    {
        if ($actor->isFeed()) {
            return __('openbook.actors.feed_empty');
        }

        if ($actor->isGroup()) {
            return __('openbook.communities.wall_empty');
        }

        if ($actor->isThreads()) {
            if ($isFollowing) {
                return __('openbook.actors.threads_waiting_for_posts');
            }

            if ($hasPendingRequest) {
                return __('openbook.actors.threads_pending_follow');
            }

            return __('openbook.actors.threads_outbox_unavailable');
        }

        return __('openbook.profile.no_posts_yet');
    }

    private function renderRemoteFollowList(Actor $actor, string $type): View
    {
        try {
            $this->collectionsFetcher->refreshIfStale($actor);
            $this->collectionsFetcher->hydrateUnresolvedMembers($actor, $type);
        } catch (\Throwable $exception) {
            report($exception);
        }

        $actor = $actor->fresh() ?? $actor;
        $remoteMembers = $this->followListQuery->remotePreview($actor, $type);

        return $this->renderFollowList(
            $this->followListQuery,
            $this->followManager,
            $actor,
            $type,
            $remoteMembers,
        );
    }
}

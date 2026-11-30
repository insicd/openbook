<?php

namespace App\Http\Controllers;

use App\Application\Queries\ActorActivityQuery;
use App\Application\Queries\ActorEventsQuery;
use App\Application\Queries\ActorMediaQuery;
use App\Application\Queries\CollectionPagination;
use App\Application\Queries\FeedCursor;
use App\Application\Queries\FeedPage;
use App\Application\Queries\FeedQuery;
use App\Application\Queries\FollowListQuery;
use App\Application\Services\CollectionManager;
use App\Application\Services\FollowManager;
use App\Application\Services\PublicWebVisibility;
use App\Application\Services\QuotedActorResolver;
use App\Domain\Accounts\User;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Actors\LocalActorResolver;
use App\Federation\Actors\LocalActorUrls;
use App\Federation\Serialization\ActorSerializer;
use App\Federation\Serialization\ProfileCollectionSerializer;
use App\Http\Controllers\Concerns\RendersFollowLists;
use App\Http\Support\ActivityPubNegotiation;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    use RendersFollowLists;

    public function __construct(
        private readonly FeedQuery $feedQuery,
        private readonly ActorMediaQuery $mediaQuery,
        private readonly ActorActivityQuery $activityQuery,
        private readonly ActorEventsQuery $eventsQuery,
        private readonly FollowManager $followManager,
        private readonly FollowListQuery $followListQuery,
        private readonly LocalActorResolver $localActors,
        private readonly QuotedActorResolver $quotedActorResolver,
        private readonly CollectionPagination $collectionPagination,
    ) {}

    /**
     * Pagina HTML "/@{username}". Le richieste ActivityPub vengono mandate
     * all'id canonico "/users/{username}" (evita mismatch Lemmy su /@ vs %40).
     */
    public function show(Request $request, string $username): View|JsonResponse|RedirectResponse
    {
        return $this->renderPersonProfile($request, $username, 'posts');
    }

    /**
     * Rullino fotografico del profilo: griglia di tutte le immagini allegate
     * ai post pubblicati dell'utente, visibili al visitatore.
     */
    public function photos(Request $request, string $username): View|RedirectResponse
    {
        return $this->renderPersonProfile($request, $username, 'photos');
    }

    /**
     * Cronologia di commenti/risposte e condivisioni visibili a questa
     * istanza. Solo utenti autenticati (route protetta): i visitatori
     * anonimi restano sul tab Post. Il tab Post resta sui contenuti
     * (e le condivisioni come card); qui non si perdono i commenti fatti altrove.
     */
    public function activity(Request $request, string $username): View|RedirectResponse
    {
        return $this->renderPersonProfile($request, $username, 'activity');
    }

    public function collection(Request $request, string $collection): View|JsonResponse|RedirectResponse
    {
        if (ActivityPubNegotiation::wantsActivityPub($request)) {
            $selected = Collection::query()->publicFederated()->with('actor.user')->findOrFail($collection);
            abort_unless(ProfileCollectionSerializer::supportsOwner($selected->actor), 404);

            return ActivityPubNegotiation::response(ProfileCollectionSerializer::serialize($selected));
        }

        $viewer = $request->user()?->actor;
        $selected = Collection::query()->visibleTo($viewer)->findOrFail($collection);
        $owner = $selected->actor;
        abort_unless($selected->isAvailable() && $owner->isLocal() && app(PublicWebVisibility::class)->allowsActor($owner), 404);

        return $this->renderPersonProfile($request, $owner->preferred_username, 'collections', $selected);
    }

    public function collections(Request $request, string $username): View|RedirectResponse
    {
        return $this->renderPersonProfile($request, $username, 'collections');
    }

    public function events(Request $request, string $username): View|RedirectResponse
    {
        return $this->renderPersonProfile($request, $username, 'events');
    }

    public function followers(User $user): View
    {
        return $this->renderFollowList($this->followListQuery, $this->followManager, $user->actor, 'followers');
    }

    public function following(User $user): View
    {
        return $this->renderFollowList($this->followListQuery, $this->followManager, $user->actor, 'following');
    }

    /**
     * Condividi il profilo locale in un messaggio privato: apre /messaggi
     * con la card gia' predisposta (link alla pagina /@{username}).
     */
    public function shareToUser(User $user): RedirectResponse
    {
        $viewer = auth()->user()->actor;
        $actor = $user->actor;

        abort_unless(
            $actor !== null && $this->quotedActorResolver->resolveForShare($viewer, $actor->id) !== null,
            404,
        );

        return redirect()->route('messages.index', ['share' => $actor->id]);
    }

    /**
     * "/users/{username}" e' l'identificatore ActivityPub canonico: con
     * negoziazione AP restituisce il documento Person/Group; per i browser
     * reindirizza alla pagina HTML ("/@..." o "/c/...").
     */
    public function redirectLegacy(Request $request, string $username): View|JsonResponse|RedirectResponse
    {
        $actor = $this->localActors->findByUsernameOrFail($username);

        if (ActivityPubNegotiation::wantsActivityPub($request)) {
            return ActivityPubNegotiation::response(ActorSerializer::serialize($actor));
        }

        if ($actor->isGroup()) {
            return redirect()->route('communities.show', $actor->preferred_username, 301);
        }

        return redirect()->route('profile.show', $actor->preferred_username, 301);
    }

    private function renderPersonProfile(Request $request, string $username, string $activeTab, ?Collection $collection = null): View|JsonResponse|RedirectResponse
    {
        $actor = $collection?->actor ?? $this->localActors->findByUsernameForPublicProfile($username);

        abort_if($actor === null, 404);

        if ($activeTab === 'posts' && ActivityPubNegotiation::wantsActivityPub($request)) {
            return redirect()->away(
                LocalActorUrls::forUsername($actor->preferred_username, $actor->isGroup())['uri'],
                301,
            );
        }

        if ($actor->isGroup()) {
            return redirect()->route('communities.show', $actor->preferred_username);
        }

        $user = $actor->user;
        abort_if($user === null, 404);

        $user->loadMissing(['profile', 'actor.endpoints', 'actor.movedTo']);

        $profileSuspended = $actor->isSuspended();

        $viewerActor = auth()->user()?->actor;

        $followersCount = Follow::query()->where('following_id', $user->actor->id)->where('status', 'accepted')->count();
        $followingCount = Follow::query()->where('follower_id', $user->actor->id)->where('status', 'accepted')->count();

        $communitiesCount = Follow::query()
            ->where('follower_id', $user->actor->id)
            ->where('status', Follow::STATUS_ACCEPTED)
            ->whereHas('following', fn ($query) => $query->where('type', Actor::TYPE_GROUP))
            ->count();

        $isFollowing = false;
        $hasPendingRequest = false;
        $autoAnnounce = false;

        if ($viewerActor !== null && $viewerActor->id !== $user->actor->id) {
            $isFollowing = $this->followManager->isFollowing($viewerActor, $user->actor);
            $hasPendingRequest = $this->followManager->hasPendingRequest($viewerActor, $user->actor);
            $autoAnnounce = $isFollowing && $this->followManager->autoAnnounces($viewerActor, $user->actor);
        }

        $pendingFollowRequests = collect();

        if ($viewerActor !== null && $viewerActor->id === $user->actor->id && $user->actor->manually_approves_followers) {
            $pendingFollowRequests = Follow::query()
                ->where('following_id', $user->actor->id)
                ->where('status', Follow::STATUS_PENDING)
                ->with('follower')
                ->latest('requested_at')
                ->get();
        }

        $posts = null;
        $media = null;
        $activity = null;
        $events = null;
        $collections = null;
        $collectedActors = null;
        $eventsArchive = $request->boolean('archivio');

        if ($profileSuspended) {
            // Nessun contenuto sotto le tab: il profilo resta solo l'avviso.
        } elseif ($activeTab === 'collections') {
            abort_unless(Collection::supportsOwner($actor), 404);
            if ($collection !== null) {
                $visibility = app(PublicWebVisibility::class);
                $localOnly = $visibility->localOnly($viewerActor);
                $collectedActors = app(CollectionManager::class)->actorsFor($collection, $viewerActor, $localOnly);
                $query = $collection->postsFor($viewerActor)->with(Post::CARD_RELATIONS);
                if ($localOnly) {
                    $visibility->constrainContent($query->getQuery());
                }
                $page = $this->collectionPagination->members($collection, $query, $request->query('after'), 20);
                abort_if($page === null, 422);
                $posts = new FeedPage($page->items, $page->nextUrl($request->url()));
            } else {
                $query = Collection::query()->orderedForOwner($actor)->visibleTo($viewerActor);
                $collections = $this->collectionPagination->collections($query, $request->query('after'), 20);
                abort_if($collections === null, 422);
            }
        } elseif ($activeTab === 'photos') {
            $media = $this->mediaQuery->forActor($user->actor, $viewerActor);
        } elseif ($activeTab === 'activity') {
            $activity = $this->activityQuery->forActor($user->actor, $viewerActor, $request);
        } elseif ($activeTab === 'events') {
            $events = $this->eventsQuery->forActor($user->actor, $viewerActor, $eventsArchive, localOnly: app(PublicWebVisibility::class)->localOnly($viewerActor));
        } else {
            $posts = $this->feedQuery->forProfile(
                $user->actor,
                $viewerActor,
                FeedCursor::fromRequest($request),
                localOnly: app(PublicWebVisibility::class)->localOnly($viewerActor),
            );
        }

        if ($posts !== null) {
            Post::annotateViewerState($posts->getCollection(), $viewerActor);
        }

        return view('profile.show', [
            'profileUser' => $user,
            'profileSuspended' => $profileSuspended,
            'activeTab' => $activeTab,
            'posts' => $posts,
            'media' => $media,
            'activity' => $activity,
            'events' => $events,
            'collections' => $collections,
            'collection' => $collection,
            'collectedActors' => $collectedActors,
            'eventsArchive' => $eventsArchive,
            'followersCount' => $followersCount,
            'followingCount' => $followingCount,
            'communitiesCount' => $communitiesCount,
            'isFollowing' => $isFollowing,
            'hasPendingRequest' => $hasPendingRequest,
            'autoAnnounce' => $autoAnnounce,
            'pendingFollowRequests' => $pendingFollowRequests,
        ]);
    }
}

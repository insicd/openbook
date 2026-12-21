<?php

namespace App\Federation\Inbox;

use App\Application\Services\AnnounceManager;
use App\Application\Services\CommentSoftDeleter;
use App\Application\Services\DeliveryStats;
use App\Application\Services\DirectMessageLinker;
use App\Application\Services\DomainBlockManager;
use App\Application\Services\EventParticipationManager;
use App\Application\Services\FollowManager;
use App\Application\Services\HashtagStats;
use App\Application\Services\LocalCommunityIngester;
use App\Application\Services\ReactionManager;
use App\Application\Services\RelayHandshakeManager;
use App\Application\Services\ReportManager;
use App\Domain\Collections\Collection;
use App\Domain\Comments\Comment;
use App\Domain\Events\Event;
use App\Domain\Events\EventAnnounce;
use App\Domain\Events\EventParticipation;
use App\Domain\Moderation\ReportTarget;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RelayActorUrls;
use App\Federation\Actors\RemoteAccountMoveHandler;
use App\Federation\Actors\RemoteActorDeletionService;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Collections\CollectionFeatureFederation;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Polls\LocalPollVoteIngester;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Serialization\ActivitySerializer;
use App\Federation\Serialization\NoteSerializer;
use App\Federation\Support\ActivityPubBoolean;
use App\Federation\Support\ActivityPubTimestamp;
use App\Federation\Support\ActivityPubUri;
use App\Federation\Support\JsonLdLanguage;
use App\Federation\Support\ObjectLink;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use JsonException;

/**
 * Trasforma un'attivita' ActivityPub verificata (una {@see InboxItem} con
 * firma valida) negli effetti di dominio corrispondenti: nuovi follow,
 * accettazioni, Mi piace, condivisioni, post/commenti remoti in cache,
 * cancellazioni. E' il contro-altare di {@see ActivitySerializer}: dove
 * quello trasforma righe in JSON-LD, questo trasforma JSON-LD in effetti sul
 * database, riusando sempre gli stessi servizi applicativi del percorso
 * locale (FollowManager, ReactionManager, AnnounceManager) cosi' che le due
 * strade restino sempre coerenti.
 *
 * Non lancia mai eccezioni per attivita' "non applicabili" (destinatario
 * sconosciuto, oggetto non risolvibile, tipo non supportato): restituisce
 * semplicemente {@see InboxItem::STATUS_IGNORED}. Le eccezioni vere e proprie
 * (errori di database, bug) risalgono al chiamante, che le registra come
 * fallimento del job e lascia alla coda il compito di ritentare.
 */
final class InboxActivityProcessor
{
    public function __construct(
        private readonly ObjectResolver $objects,
        private readonly ActivityDelivery $delivery,
        private readonly FollowManager $followManager,
        private readonly ReactionManager $reactionManager,
        private readonly AnnounceManager $announceManager,
        private readonly RemoteActorResolver $remoteActorResolver,
        private readonly RemoteNoteUpserter $noteUpserter,
        private readonly DirectMessageShareResolver $messageShares,
        private readonly DirectMessageLinker $messageLinker,
        private readonly RemoteNoteDocumentFetcher $noteDocumentFetcher,
        private readonly InboxReplyForwarder $replyForwarder,
        private readonly CommentSoftDeleter $commentSoftDeleter,
        private readonly RemoteActorDeletionService $remoteActorDeletion,
        private readonly RemoteEventIngester $eventIngester,
        private readonly RemoteEventDeletionService $eventDeletion,
        private readonly EventParticipationManager $eventParticipations,
        private readonly RemoteEventCommentIngester $eventComments,
        private readonly RelayHandshakeManager $relayHandshakes,
        private readonly DomainBlockManager $domainBlocks,
        private readonly RemoteAccountMoveHandler $accountMoves,
        private readonly LocalCommunityIngester $communityIngester,
        private readonly LocalPollVoteIngester $pollVotes,
        private readonly ReportManager $reports,
        private readonly CollectionFeatureFederation $collectionFeatures,
    ) {}

    public function process(InboxItem $item): string
    {
        try {
            $activity = json_decode($item->payload, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return InboxItem::STATUS_IGNORED;
        }

        if (! is_array($activity)) {
            return InboxItem::STATUS_IGNORED;
        }

        $signer = $this->objects->resolveActor($item->actor_uri);

        if ($signer === null || $signer->isLocal()) {
            return InboxItem::STATUS_IGNORED;
        }

        if ($this->domainBlocks->isBlockedUrl($signer->uri)) {
            return InboxItem::STATUS_IGNORED;
        }

        if (in_array($item->activity_type, ['Create', 'Update', 'Announce'], true)
            && $this->hasBlockedContentOrigin($activity['object'] ?? null)) {
            return InboxItem::STATUS_IGNORED;
        }

        $item->loadMissing('targetActor', 'relay');
        $inboxTarget = $item->targetActor;
        $fromRelay = $item->relay?->acceptsIncomingActivities() === true;

        $status = match ($item->activity_type) {
            'Move' => $this->accountMoves->handle($activity, $signer),
            'Flag' => $this->handleFlag($activity, $signer),
            'Follow' => $this->handleFollow($activity, $signer),
            'FeatureRequest' => $this->collectionFeatures->receiveRequest($activity, $signer, $inboxTarget)
                ? InboxItem::STATUS_PROCESSED : InboxItem::STATUS_IGNORED,
            'Accept' => $this->handleAccept($activity, $signer),
            'Reject' => $this->handleReject($activity, $signer),
            'Undo' => $this->handleUndo($activity, $signer),
            'Create' => $this->handleCreateOrUpdate($activity, $signer, $inboxTarget, $fromRelay, $item),
            'Update' => ($item->received_via['origin_post_update'] ?? false) === true
                ? $this->handleOriginPostUpdate($activity['object'], $signer, $fromRelay)
                : $this->handleUpdate($activity, $signer, $inboxTarget, $fromRelay, $item),
            'Delete' => $this->handleDelete($activity, $signer),
            'Like' => $this->handleLike($activity, $signer),
            'Add', 'Remove' => $this->handleFeaturedChange($activity, $signer),
            'Join' => $this->handleEventJoin($activity, $signer),
            'Leave' => $this->handleEventLeave($activity, $signer),
            'Announce' => $this->handleAnnounce($activity, $signer, $inboxTarget, $fromRelay, $item),
            default => InboxItem::STATUS_IGNORED,
        };
        if ($status === InboxItem::STATUS_PROCESSED && in_array($item->activity_type, ['Create', 'Update', 'Announce'], true)) {
            app(DeliveryStats::class)->recordInbox($activity, $item);
        }

        return $status;
    }

    /** @param array<string, mixed> $note */
    private function handleOriginPostUpdate(array $note, Actor $author, bool $fromRelay): string
    {
        if ($fromRelay && $this->noteUpserter->visibilityFromAudience($note) !== Post::VISIBILITY_PUBLIC) {
            return InboxItem::STATUS_IGNORED;
        }

        $post = $this->noteUpserter->upsertPost(
            $note,
            $note['id'],
            $author,
            RemotePostObject::body($note),
            now(),
            notifyMentions: false,
            trackDelivery: false,
            requireNewerPublicRevision: true,
        );

        return $post !== null ? InboxItem::STATUS_PROCESSED : InboxItem::STATUS_IGNORED;
    }

    /** @param array<string, mixed> $activity */
    private function handleFlag(array $activity, Actor $sender): string
    {
        $objects = $activity['object'] ?? null;
        $objects = is_array($objects) && array_is_list($objects) ? $objects : [$objects];
        $targets = [];
        foreach ($objects as $object) {
            $uri = $this->objectId($object);
            $reference = $uri === null ? null : $this->objects->resolveLocalReference($uri);
            if ($reference === null) {
                continue;
            }
            $subject = $reference['subject'];
            if ($subject !== null) {
                if (! ReportTarget::isLocalPersonSubject($subject)) {
                    continue;
                }
            } elseif ($reference['type'] === ReportTarget::TYPE_ACTOR) {
                continue;
            }
            $targets[] = ['uri' => $uri, ...$reference];
        }

        if ($targets === []) {
            return InboxItem::STATUS_IGNORED;
        }
        $details = is_string($activity['content'] ?? null)
            ? RemoteContentSanitizer::toPlainText($activity['content'])
            : null;
        $this->reports->recordFederated($sender, $activity['id'], $details, $targets);

        return InboxItem::STATUS_PROCESSED;
    }

    /** @param array<string, mixed> $activity */
    private function handleFeaturedChange(array $activity, Actor $signer): string
    {
        $target = $this->objectId($activity['target'] ?? null);
        $signer->loadMissing('endpoints');
        if ($target !== null && $target === $signer->endpoints?->featured_collections) {
            Actor::query()->whereKey($signer->id)->toBase()->update(['featured_collections_fetched_at' => null]);

            return InboxItem::STATUS_PROCESSED;
        }
        if ($target !== null && $this->invalidateProfileCollection($signer, $target)) {
            return InboxItem::STATUS_PROCESSED;
        }
        if ($target === null || $signer->endpoints?->featured !== $target) {
            return InboxItem::STATUS_IGNORED;
        }

        $signer->forceFill(['featured_fetched_at' => null])->saveQuietly();

        return InboxItem::STATUS_PROCESSED;
    }

    private function invalidateProfileCollection(Actor $owner, string $uri): bool
    {
        $collection = Collection::query()->where('actor_id', $owner->id)->where('remote_uri', $uri)->first();
        if ($collection === null) {
            return false;
        }
        DB::transaction(function () use ($collection, $owner): void {
            Actor::query()->whereKey($owner->id)->toBase()->update(['featured_collections_fetched_at' => null]);
            Collection::query()->whereKey($collection->id)->toBase()->update(['refreshed_at' => null]);
        });

        return true;
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    private function handleFollow(array $activity, Actor $follower): string
    {
        $target = $this->objects->resolveActor($this->objectId($activity['object'] ?? null) ?? '');

        if ($target === null || ! $target->isLocal() || ! $target->isActive()) {
            return InboxItem::STATUS_IGNORED;
        }

        // L'Actor /relay e' un endpoint tecnico: puo' essere seguito solo
        // da altri Actor applicativi, non da profili utente ordinari.
        if ($target->uri === RelayActorUrls::all()['uri'] && ! $follower->isApplication()) {
            return InboxItem::STATUS_IGNORED;
        }

        try {
            $follow = $this->followManager->follow($follower, $target);
        } catch (InvalidArgumentException) {
            return InboxItem::STATUS_IGNORED;
        }

        $follow->forceFill(['remote_activity_uri' => (string) $activity['id']])->save();

        if (ActivityPubBoolean::isPresent(
            $activity,
            'notify',
            'http://joinmastodon.org/ns#notify',
            'https://joinmastodon.org/ns#notify',
        )) {
            $follow->forceFill([
                'notify' => ActivityPubBoolean::fromDocument(
                    $activity,
                    'notify',
                    'http://joinmastodon.org/ns#notify',
                    'https://joinmastodon.org/ns#notify',
                ),
            ])->save();
        }

        $follow->setRelation('follower', $follower);
        $follow->setRelation('following', $target);

        if ($follow->isAccepted()) {
            $this->delivery->deliverTo($target, $follower, ActivitySerializer::accept($follow));
        }

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    private function handleAccept(array $activity, Actor $remoteTarget): string
    {
        $featureResponse = $this->collectionFeatures->receiveResponse($activity, $remoteTarget, true);
        if ($featureResponse !== null) {
            return $featureResponse ? InboxItem::STATUS_PROCESSED : InboxItem::STATUS_IGNORED;
        }
        if ($this->relayHandshakes->receiveResponse($activity, $remoteTarget, true)) {
            return InboxItem::STATUS_PROCESSED;
        }

        $participation = $this->resolveOutgoingEventParticipation($activity['object'] ?? null, $remoteTarget);

        if ($participation !== null) {
            $this->eventParticipations->respond($participation, $remoteTarget, true);

            return InboxItem::STATUS_PROCESSED;
        }

        $follow = $this->resolveOutgoingFollow($activity['object'] ?? null, $remoteTarget);

        if ($follow === null) {
            return InboxItem::STATUS_IGNORED;
        }

        try {
            $this->followManager->accept($remoteTarget, $follow->follower);
        } catch (ModelNotFoundException) {
            return InboxItem::STATUS_IGNORED;
        }

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    private function handleReject(array $activity, Actor $remoteTarget): string
    {
        $featureResponse = $this->collectionFeatures->receiveResponse($activity, $remoteTarget, false);
        if ($featureResponse !== null) {
            return $featureResponse ? InboxItem::STATUS_PROCESSED : InboxItem::STATUS_IGNORED;
        }
        if ($this->relayHandshakes->receiveResponse($activity, $remoteTarget, false)) {
            return InboxItem::STATUS_PROCESSED;
        }

        $participation = $this->resolveOutgoingEventParticipation($activity['object'] ?? null, $remoteTarget);

        if ($participation !== null) {
            $this->eventParticipations->respond($participation, $remoteTarget, false);

            return InboxItem::STATUS_PROCESSED;
        }

        $follow = $this->resolveOutgoingFollow($activity['object'] ?? null, $remoteTarget);

        if ($follow === null) {
            return InboxItem::STATUS_IGNORED;
        }

        try {
            $this->followManager->reject($remoteTarget, $follow->follower);
        } catch (ModelNotFoundException) {
            return InboxItem::STATUS_IGNORED;
        }

        return InboxItem::STATUS_PROCESSED;
    }

    private function resolveOutgoingEventParticipation(mixed $object, Actor $remoteActor): ?EventParticipation
    {
        $activityUri = $this->objectId($object);
        $participation = $activityUri !== null
            ? EventParticipation::query()->where('activity_uri', $activityUri)->first()
            : null;

        if ($participation === null && is_array($object) && ($object['type'] ?? null) === 'Join') {
            $localActor = $this->resolveLocalActorByUri($this->actorUri($object['actor'] ?? null));
            $eventUri = $this->objectId($object['object'] ?? null);

            if ($localActor !== null && $eventUri !== null) {
                $participation = EventParticipation::query()
                    ->where('actor_id', $localActor->id)
                    ->whereHas('event', fn ($query) => $query->where('uri', $eventUri))
                    ->first();
            }
        }

        if ($participation === null) {
            return null;
        }

        $participation->loadMissing('actor', 'event.attributions');

        if (! $participation->actor->isLocal() || ! $this->eventIngester->canManage($participation->event, $remoteActor)) {
            return null;
        }

        return $participation;
    }

    /**
     * Risolve un Follow *originato da questa istanza* (verso un target
     * remoto) a partire dall'"object" di un Accept/Reject.
     *
     * Lemmy e altri server possono (a) percent-encodare gli URI (`%40` al
     * posto di `@`), (b) annidare l'actor come oggetto `{id}`, (c) riferire
     * il Follow solo per id. Si prova nell'ordine: follower locale + target,
     * id dell'attivita' Follow, infine unico pending verso quel target.
     */
    private function resolveOutgoingFollow(mixed $object, Actor $remoteTarget): ?Follow
    {
        if (is_array($object)) {
            $follower = $this->resolveLocalActorByUri($this->actorUri($object['actor'] ?? null));

            if ($follower !== null) {
                $follow = Follow::query()
                    ->where('follower_id', $follower->id)
                    ->where('following_id', $remoteTarget->id)
                    ->first();

                if ($follow !== null) {
                    return $follow;
                }
            }

            // Follow incorporato: object = URI del Group/Person remoto.
            $embeddedTargetUri = $this->normalizeUri($this->objectId($object['object'] ?? null) ?? '');

            if ($embeddedTargetUri !== '' && $embeddedTargetUri === $this->normalizeUri($remoteTarget->uri)) {
                if ($follower !== null) {
                    return Follow::query()
                        ->where('follower_id', $follower->id)
                        ->where('following_id', $remoteTarget->id)
                        ->first();
                }
            }
        }

        $objectId = $this->objectId($object);

        if (is_string($objectId) && $objectId !== '') {
            if (preg_match('#([0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12})\s*$#', $objectId, $matches) === 1) {
                $follow = Follow::query()
                    ->where('id', $matches[1])
                    ->where('following_id', $remoteTarget->id)
                    ->first();

                if ($follow !== null) {
                    return $follow;
                }
            }
        }

        // Ultima risorsa: un solo Follow pending locale verso questo remoto
        // (tipico dopo un Accept Lemmy con object mal formattato ma firmato
        // correttamente dal Group a cui ci si e' iscritti).
        $pending = Follow::query()
            ->where('following_id', $remoteTarget->id)
            ->where('status', Follow::STATUS_PENDING)
            ->whereIn('follower_id', function ($query) {
                $query->select('id')->from('actors')->where('is_local', true);
            })
            ->limit(2)
            ->get();

        return $pending->count() === 1 ? $pending->first() : null;
    }

    private function resolveLocalActorByUri(?string $uri): ?Actor
    {
        if ($uri === null || $uri === '') {
            return null;
        }

        $normalized = $this->normalizeUri($uri);

        return Actor::query()
            ->where('is_local', true)
            ->where(function ($query) use ($uri, $normalized) {
                $query->where('uri', $uri)->orWhere('uri', $normalized);
            })
            ->first();
    }

    /**
     * URI actor da stringa o oggetto incorporato `{ "id": "..." }`.
     */
    private function actorUri(mixed $value): ?string
    {
        if (is_string($value) && $value !== '') {
            return $this->normalizeUri($value);
        }

        if (is_array($value) && is_string($value['id'] ?? null) && $value['id'] !== '') {
            return $this->normalizeUri($value['id']);
        }

        return null;
    }

    /**
     * Normalizza percent-encoding nel path (`%40` → `@`) per confrontare URI
     * echoati da server remoti con quelli salvati localmente.
     */
    private function normalizeUri(string $uri): string
    {
        return ActivityPubUri::normalize($uri);
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    private function handleUndo(array $activity, Actor $actor): string
    {
        $object = $activity['object'] ?? null;
        $type = is_array($object) ? ($object['type'] ?? null) : null;

        return match ($type) {
            'Follow' => $this->handleUndoFollow($object, $actor),
            'Like' => $this->handleUndoLike($object, $actor),
            'Announce' => $this->handleUndoAnnounce($object, $actor),
            'Join' => $this->handleUndoEventJoin($object, $actor),
            default => $this->handleUndoByReference($object, $actor),
        };
    }

    /**
     * Un Undo il cui "object" e' solo un id (senza tipo incorporato): l'unico
     * caso che possiamo comunque gestire con i dati gia' disponibili e' un
     * Undo(Follow) in cui l'id corrisponde a quello che avevamo registrato
     * per la richiesta di follow remota in ingresso.
     */
    private function handleUndoByReference(mixed $object, Actor $actor): string
    {
        $objectId = $this->objectId($object);

        if ($objectId === null) {
            return InboxItem::STATUS_IGNORED;
        }

        $eventAnnounce = EventAnnounce::query()
            ->where('actor_id', $actor->id)
            ->where('uri', $objectId)
            ->first();

        if ($eventAnnounce !== null) {
            $eventAnnounce->delete();

            return InboxItem::STATUS_PROCESSED;
        }

        $participation = EventParticipation::query()
            ->where('actor_id', $actor->id)
            ->where('activity_uri', $objectId)
            ->first();

        if ($participation !== null && $this->eventParticipations->receiveLeave($actor, $participation->event, $objectId)) {
            return InboxItem::STATUS_PROCESSED;
        }

        $follow = Follow::query()
            ->where('follower_id', $actor->id)
            ->where('remote_activity_uri', $objectId)
            ->first();

        if ($follow === null) {
            return InboxItem::STATUS_IGNORED;
        }

        $this->followManager->unfollow($actor, $follow->following);

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $embeddedFollow
     */
    private function handleUndoFollow(array $embeddedFollow, Actor $actor): string
    {
        $targetUri = $this->objectId($embeddedFollow['object'] ?? null);
        $target = $targetUri !== null ? Actor::query()->where('uri', $targetUri)->first() : null;

        if ($target === null) {
            return InboxItem::STATUS_IGNORED;
        }

        $this->followManager->unfollow($actor, $target);

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $embeddedLike
     */
    private function handleUndoLike(array $embeddedLike, Actor $actor): string
    {
        $targetUri = $this->objectId($embeddedLike['object'] ?? null);
        $target = $targetUri !== null
            ? ($this->objects->resolveEvent($targetUri) ?? $this->objects->resolveEventComment($targetUri) ?? $this->objects->resolvePostOrComment($targetUri))
            : null;

        if ($target === null || $target->actor === null || ! $target->actor->isLocal()) {
            return InboxItem::STATUS_IGNORED;
        }

        $this->reactionManager->unlike($actor, $target);

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $embeddedAnnounce
     */
    private function handleUndoAnnounce(array $embeddedAnnounce, Actor $actor): string
    {
        $targetUri = $this->objectId($embeddedAnnounce['object'] ?? null);
        $event = $targetUri !== null ? $this->objects->resolveEvent($targetUri) : null;

        if ($event !== null) {
            $this->eventIngester->undoAnnounce($event, $actor);

            return InboxItem::STATUS_PROCESSED;
        }

        $post = $targetUri !== null ? $this->objects->resolvePost($targetUri) : null;

        if ($post === null) {
            return InboxItem::STATUS_IGNORED;
        }

        $this->announceManager->unannounce($actor, $post);

        return InboxItem::STATUS_PROCESSED;
    }

    /** @param array<string, mixed> $embeddedJoin */
    private function handleUndoEventJoin(array $embeddedJoin, Actor $actor): string
    {
        if ($this->actorUri($embeddedJoin['actor'] ?? null) !== $this->normalizeUri($actor->activityPubId())) {
            return InboxItem::STATUS_IGNORED;
        }

        $eventUri = $this->objectId($embeddedJoin['object'] ?? null);
        $event = $eventUri !== null ? $this->objects->resolveEvent($eventUri) : null;
        $activityUri = $this->objectId($embeddedJoin);

        if ($event === null || ! $this->eventParticipations->receiveLeave($actor, $event, $activityUri)) {
            return InboxItem::STATUS_IGNORED;
        }

        return InboxItem::STATUS_PROCESSED;
    }

    /** @param array<string, mixed> $activity */
    private function handleEventJoin(array $activity, Actor $actor): string
    {
        if ($this->actorUri($activity['actor'] ?? null) !== $this->normalizeUri($actor->activityPubId())) {
            return InboxItem::STATUS_IGNORED;
        }

        $eventUri = $this->objectId($activity['object'] ?? null);
        $event = $eventUri !== null ? $this->objects->resolveEvent($eventUri) : null;
        $activityUri = $this->objectId($activity);

        if ($event === null || $activityUri === null || $event->isRemote()) {
            return InboxItem::STATUS_IGNORED;
        }

        return $this->eventParticipations->receiveJoin($actor, $event, $activityUri) !== null
            ? InboxItem::STATUS_PROCESSED
            : InboxItem::STATUS_IGNORED;
    }

    /** @param array<string, mixed> $activity */
    private function handleEventLeave(array $activity, Actor $actor): string
    {
        if ($this->actorUri($activity['actor'] ?? null) !== $this->normalizeUri($actor->activityPubId())) {
            return InboxItem::STATUS_IGNORED;
        }

        $eventUri = $this->objectId($activity['object'] ?? null);
        $event = $eventUri !== null ? $this->objects->resolveEvent($eventUri) : null;

        if ($event === null || $event->isRemote() || ! $this->eventParticipations->receiveLeave($actor, $event)) {
            return InboxItem::STATUS_IGNORED;
        }

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    private function handleLike(array $activity, Actor $actor): string
    {
        $targetUri = $this->objectId($activity['object'] ?? null);
        $target = $targetUri !== null
            ? ($this->objects->resolveEvent($targetUri) ?? $this->objects->resolveEventComment($targetUri) ?? $this->objects->resolvePostOrComment($targetUri))
            : null;

        if ($target === null || $target->actor === null || ! $target->actor->isLocal()) {
            return InboxItem::STATUS_IGNORED;
        }

        $this->reactionManager->like($actor, $target);

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * Condivisione classica (Person/bot che Annuncia un post) oppure
     * ritrasmissione FEP-1b12 (Group che Annuncia una Note/Page).
     * Se l'oggetto non e' ancora in cache, si recupera/incorpora come per
     * i Group: cosi' i boost di bot (es. tags.pub) compaiono nel feed di
     * chi li segue anche se il post originale non era conosciuto.
     *
     * @param  array<string, mixed>  $activity
     */
    private function handleAnnounce(array $activity, Actor $actor, ?Actor $inboxTarget = null, bool $fromRelay = false, ?InboxItem $source = null): string
    {
        $fetchedAnnouncedNote = null;
        $eventDocument = is_array($activity['object'] ?? null)
            ? RemoteEventObject::unwrap($activity['object'])
            : null;

        if ($eventDocument !== null) {
            $eventDocument = $this->mergeActivityAudience($activity, $eventDocument);

            if ($fromRelay && RemoteEventObject::visibility($eventDocument) !== Event::VISIBILITY_PUBLIC) {
                return InboxItem::STATUS_IGNORED;
            }

            $event = $this->eventIngester->ingest($eventDocument, $actor, 'Announce', $inboxTarget, trackDelivery: false);

            if ($event === null) {
                return InboxItem::STATUS_IGNORED;
            }

            // L'Announce del relay e' solo il contenitore di trasporto: non
            // rappresenta una condivisione sociale effettuata dal relay.
            if (! $fromRelay) {
                $this->eventIngester->recordAnnounce($event, $actor, $activity);
            }

            return InboxItem::STATUS_PROCESSED;
        }

        if (is_string($activity['object'] ?? null)) {
            $event = $this->objects->resolveEvent($activity['object']);

            if ($event === null && $this->objects->resolvePost($activity['object']) === null) {
                $document = $this->noteDocumentFetcher->fetchDocument($activity['object'], $inboxTarget);

                if ($this->hasBlockedContentOrigin($document)) {
                    return InboxItem::STATUS_IGNORED;
                }

                $eventDocument = $document !== null ? RemoteEventObject::unwrap($document) : null;

                if ($eventDocument !== null) {
                    $eventDocument = $this->mergeActivityAudience($activity, $eventDocument);

                    if (! $fromRelay || RemoteEventObject::visibility($eventDocument) === Event::VISIBILITY_PUBLIC) {
                        $event = $this->eventIngester->ingest($eventDocument, $actor, 'Announce', $inboxTarget, trackDelivery: false);
                    }
                } elseif ($document !== null) {
                    $fetchedAnnouncedNote = RemotePostObject::unwrap($document);
                }
            }

            if ($event !== null) {
                if ($fromRelay && $event->visibility !== Event::VISIBILITY_PUBLIC) {
                    return InboxItem::STATUS_IGNORED;
                }

                if (! $fromRelay) {
                    $this->eventIngester->recordAnnounce($event, $actor, $activity);
                }

                return InboxItem::STATUS_PROCESSED;
            }
        }

        [$targetUri, $embeddedNote] = $this->announceObject(
            is_array($activity['object'] ?? null)
                ? JsonLdLanguage::inherit($activity['object'], $activity)
                : ($activity['object'] ?? null),
        );
        $fetched = $embeddedNote === null && $fetchedAnnouncedNote !== null;
        $embeddedNote ??= $fetchedAnnouncedNote;

        $post = $targetUri !== null ? $this->objects->resolvePost($targetUri) : null;

        // Post sconosciuto: fetch/upsert solo se chi Annuncia e' seguito in
        // locale (altrimenti non comparirebbe nel feed e occuperebbe solo spazio).
        if ($post === null) {
            if (! $fromRelay && ! $this->hasLocalFollower($actor)) {
                return InboxItem::STATUS_IGNORED;
            }

            $post = $this->resolveAnnouncedRemotePost($targetUri, $embeddedNote, $fromRelay, $source, $fetched, PostReceivedVia::inbox($source, $actor));
        }

        if ($post === null) {
            return InboxItem::STATUS_IGNORED;
        }

        $post->loadMissing('actor');

        if ($fromRelay && $post->visibility !== Post::VISIBILITY_PUBLIC) {
            return InboxItem::STATUS_IGNORED;
        }

        // Rilevanza: post di autore locale (boost del nostro contenuto) oppure
        // chi Annuncia e' seguito da almeno un Actor locale.
        if (! $fromRelay && ! $post->actor->isLocal() && ! $this->hasLocalFollower($actor)) {
            return InboxItem::STATUS_IGNORED;
        }

        // I relay usano Announce come busta di trasporto. Il post e' ormai
        // importato, ma il relay non deve risultare come autore di un boost.
        if ($fromRelay) {
            return InboxItem::STATUS_PROCESSED;
        }

        $occurredAt = null;

        if ($actor->isGroup()) {
            $occurredAt = $post->published_at;
        } elseif (! $post->actor->isLocal()
            && isset($activity['published'])
            && is_string($activity['published'])
        ) {
            $occurredAt = ActivityPubTimestamp::parse($activity['published']);
        }

        $this->announceManager->announce(
            $actor,
            $post,
            notify: $post->actor->isLocal(),
            occurredAt: $occurredAt,
        );

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @return array{0: ?string, 1: ?array<string, mixed>}
     */
    private function announceObject(mixed $object): array
    {
        if (is_string($object) && $object !== '') {
            return [$object, null];
        }

        if (! is_array($object)) {
            return [null, null];
        }

        $postable = RemotePostObject::unwrap($object);

        if ($postable !== null) {
            $uri = is_string($postable['id'] ?? null) ? $postable['id'] : null;

            return [$uri, $postable];
        }

        return [$this->objectId($object), null];
    }

    /**
     * Risolve il post oggetto di un Announce non ancora in cache: Note/Page
     * incorporata oppure fetch HTTP dell'URI (Person e Group).
     *
     * @param  array<string, mixed>|null  $embeddedNote
     */
    private function resolveAnnouncedRemotePost(?string $targetUri, ?array $embeddedNote, bool $requirePublic = false, ?InboxItem $source = null, bool $fetched = false, ?array $receivedVia = null): ?Post
    {
        $note = $embeddedNote;

        if ($note === null && is_string($targetUri) && $targetUri !== '') {
            $note = $this->noteDocumentFetcher->fetch($targetUri);
            $fetched = true;
        }

        if ($note === null || ! RemotePostObject::isPostable($note['type'] ?? null)) {
            return null;
        }

        if ($this->hasBlockedContentOrigin($note)) {
            return null;
        }

        if ($requirePublic && $this->noteUpserter->visibilityFromAudience($note) !== Post::VISIBILITY_PUBLIC) {
            return null;
        }

        if (RemotePostObject::hasType($note['type'] ?? null, 'Question')
            && ! $fetched
            && ! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $source?->actor_uri ?? '')) {
            $note = is_string($targetUri) ? $this->noteDocumentFetcher->fetch($targetUri) : null;
            if ($note === null || ! RemotePostObject::hasType($note['type'] ?? null, 'Question')) {
                return null;
            }
            $fetched = true;
        }
        if ($fetched) {
            if (RemotePostObject::hasType($note['type'] ?? null, 'Question') && ($note['id'] ?? null) !== $targetUri) {
                return null;
            }
            $source = null;
        }

        $noteUri = is_string($note['id'] ?? null) ? $note['id'] : $targetUri;

        if (! is_string($noteUri) || $noteUri === '') {
            return null;
        }

        $existing = $this->objects->resolvePost($noteUri);

        if ($existing !== null) {
            return $existing;
        }

        // Solo post originali: le risposte annunciate senza padre in cache
        // non sono agganciabili in modo utile.
        if (($note['inReplyTo'] ?? null) !== null) {
            return null;
        }

        $authorUri = RemotePostObject::primaryAuthorUri($note['attributedTo'] ?? null);

        if ($authorUri === null) {
            return null;
        }

        // Come l'outbox Group: l'autore del post boostato e' spesso sconosciuto
        // (tags.pub Annuncia solo l'URI). ObjectResolver non basta.
        $author = $this->objects->resolveActor($authorUri)
            ?? $this->remoteActorResolver->resolveByUri($authorUri);

        if ($author === null) {
            return null;
        }

        $visibility = $this->noteUpserter->visibilityFromAudience($note);

        if (($requirePublic && $visibility !== Post::VISIBILITY_PUBLIC)
            || ! in_array($visibility, [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED], true)) {
            return null;
        }

        $body = RemotePostObject::body($note);
        $publishedAt = ActivityPubTimestamp::parse(
            isset($note['published']) && is_string($note['published']) ? $note['published'] : null,
        );

        return $this->noteUpserter->upsertPost($note, $noteUri, $author, $body, $publishedAt, notifyMentions: false, source: $source, trackDelivery: false, receivedVia: $receivedVia);
    }

    private function hasLocalFollower(Actor $actor): bool
    {
        return DB::table('follows')
            ->where('following_id', $actor->id)
            ->where('status', Follow::STATUS_ACCEPTED)
            ->whereIn('follower_id', function ($query) {
                $query->select('id')->from('actors')->where('is_local', true);
            })
            ->exists();
    }

    /**
     * @param  array<string, mixed>  $activity
     */
    private function handleDelete(array $activity, Actor $actor): string
    {
        $objectId = $this->objectId($activity['object'] ?? null);

        if ($objectId === null) {
            return InboxItem::STATUS_IGNORED;
        }

        if ($this->collectionFeatures->receiveRevocation($objectId, $actor)) {
            return InboxItem::STATUS_PROCESSED;
        }

        if ($this->normalizeUri($objectId) === $this->normalizeUri($actor->uri)) {
            return $this->remoteActorDeletion->delete($actor)
                ? InboxItem::STATUS_PROCESSED
                : InboxItem::STATUS_IGNORED;
        }

        if ($this->invalidateProfileCollection($actor, $objectId)) {
            return InboxItem::STATUS_PROCESSED;
        }

        $event = $this->objects->resolveEvent($objectId);

        if ($event !== null) {
            if (! $this->eventIngester->canManage($event, $actor)) {
                return InboxItem::STATUS_IGNORED;
            }

            $this->eventDeletion->delete($event);

            return InboxItem::STATUS_PROCESSED;
        }

        $eventComment = $this->objects->resolveEventComment($objectId);

        if ($eventComment !== null) {
            if ($eventComment->actor_id !== $actor->id) {
                return InboxItem::STATUS_IGNORED;
            }

            $this->eventComments->delete($eventComment);

            return InboxItem::STATUS_PROCESSED;
        }

        $target = $this->objects->resolvePostOrComment($objectId);

        if ($target === null || $target->actor_id !== $actor->id) {
            // Sconosciuto localmente, oppure l'autore non coincide con chi
            // firma la richiesta: in entrambi i casi non c'e' nulla da fare.
            return InboxItem::STATUS_IGNORED;
        }

        if ($target instanceof Post) {
            if (! $target->isPublished()) {
                return InboxItem::STATUS_PROCESSED;
            }
            DB::transaction(function () use ($target): void {
                $locked = Post::query()->whereKey($target->id)->lockForUpdate()->first();
                if ($locked === null || ! $locked->isPublished()) {
                    return;
                }
                $statsBefore = app(HashtagStats::class)->snapshot($locked);
                $locked->update(['title' => null, 'content_warning' => null, 'body' => '', 'status' => Post::STATUS_DELETED]);
                $locked->location()->delete();
                app(HashtagStats::class)->changed($statsBefore, null);
            });
        } else {
            DB::transaction(function () use ($activity, $actor, $target): void {
                $parent = $target->parent_comment_id === null ? $target->post : $target->parent;
                if ($parent !== null) {
                    $this->replyForwarder->forward($activity, $actor, $parent, $target);
                }
                $this->commentSoftDeleter->delete($target);
            });
        }

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * Un "Update" trasporta rappresentazioni diverse a seconda del tipo del
     * suo "object": una Note (post o commento gia' noto, o nuovo se mai
     * ricevuto) oppure un intero documento Person/Group, usato dagli altri
     * server per notificare un cambio al profilo di un proprio utente (nome,
     * biografia, avatar, copertina, account protetto). In quest'ultimo caso
     * il documento viene applicato direttamente alla cache locale
     * dell'Actor, senza bisogno di rifare la richiesta HTTP che
     * {@see RemoteActorResolver} farebbe comunque al prossimo utilizzo (ma
     * solo dopo la scadenza della cache).
     *
     * @param  array<string, mixed>  $activity
     */
    private function handleUpdate(array $activity, Actor $signer, ?Actor $inboxTarget = null, bool $fromRelay = false, ?InboxItem $source = null): string
    {
        $rawObject = $activity['object'] ?? null;
        if (is_string($rawObject) && $this->invalidateProfileCollection($signer, $rawObject)) {
            return InboxItem::STATUS_PROCESSED;
        }

        $object = is_string($rawObject)
            ? $this->noteDocumentFetcher->fetchDocument($rawObject, $inboxTarget)
            : $rawObject;

        if ($this->hasBlockedContentOrigin($object)) {
            return InboxItem::STATUS_IGNORED;
        }

        $type = is_array($object) ? ($object['type'] ?? null) : null;

        if (in_array('FeaturedCollection', (array) $type, true)) {
            $uri = $this->objectId($object);

            return $uri !== null && $this->invalidateProfileCollection($signer, $uri)
                ? InboxItem::STATUS_PROCESSED : InboxItem::STATUS_IGNORED;
        }

        if (is_array($object) && RemotePostObject::isPostable($type)) {
            return $this->handleCreateOrUpdate($activity, $signer, $inboxTarget, $fromRelay, $source);
        }

        if (is_array($object) && RemoteEventObject::isEvent($type)) {
            $document = $this->mergeActivityAudience($activity, $object);

            if ($fromRelay && RemoteEventObject::visibility($document) !== Event::VISIBILITY_PUBLIC) {
                return InboxItem::STATUS_IGNORED;
            }

            return $this->eventIngester->ingest($document, $signer, 'Update', $inboxTarget, trackDelivery: false) !== null
                ? InboxItem::STATUS_PROCESSED
                : InboxItem::STATUS_IGNORED;
        }

        return match ($type) {
            'Person', 'Group', 'Service', 'Application', 'Organization' => $this->handleUpdateActor($object, $signer),
            default => InboxItem::STATUS_IGNORED,
        };
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function handleUpdateActor(array $document, Actor $signer): string
    {
        $documentId = is_string($document['id'] ?? null) ? $document['id'] : null;

        if ($documentId === null || $documentId !== $signer->uri) {
            // Un Actor puo' aggiornare solo il proprio documento: l'id
            // dichiarato deve coincidere con chi ha firmato la richiesta,
            // gia' verificata a livello di trasporto.
            return InboxItem::STATUS_IGNORED;
        }

        $updated = $this->remoteActorResolver->applyRemoteDocument($document, $signer->uri, fromInboxUpdate: true);

        return $updated !== null ? InboxItem::STATUS_PROCESSED : InboxItem::STATUS_IGNORED;
    }

    /**
     * Gestisce Create/Update di oggetti postabili (Note, Page, Article,
     * Video, Image). Le risposte (inReplyTo) restano solo Note. Se "object"
     * e' solo un id remoto, viene recuperato via fetch firmato.
     *
     * @param  array<string, mixed>  $activity
     */
    private function handleCreateOrUpdate(array $activity, Actor $actor, ?Actor $inboxTarget = null, bool $fromRelay = false, ?InboxItem $source = null): string
    {
        $object = $activity['object'] ?? null;
        $resolvedDocument = is_string($object)
            ? $this->noteDocumentFetcher->fetchDocument($object, $inboxTarget)
            : (is_array($object) ? $object : null);

        if ($this->hasBlockedContentOrigin($resolvedDocument)) {
            return InboxItem::STATUS_IGNORED;
        }

        $eventDocument = $resolvedDocument !== null ? RemoteEventObject::unwrap($resolvedDocument) : null;

        if ($eventDocument !== null) {
            $eventDocument = $this->mergeActivityAudience($activity, $eventDocument);

            if ($fromRelay && RemoteEventObject::visibility($eventDocument) !== Event::VISIBILITY_PUBLIC) {
                return InboxItem::STATUS_IGNORED;
            }

            return $this->eventIngester->ingest($eventDocument, $actor, 'Create', $inboxTarget, trackDelivery: false) !== null
                ? InboxItem::STATUS_PROCESSED
                : InboxItem::STATUS_IGNORED;
        }

        if (is_array($object) && $resolvedDocument !== null) {
            $resolvedDocument = JsonLdLanguage::inherit($resolvedDocument, $activity);
        }

        $note = $this->resolveCreateObject($resolvedDocument ?? $object);

        if ($note === null || ! RemotePostObject::isPostable($note['type'] ?? null)) {
            return InboxItem::STATUS_IGNORED;
        }

        if (RemotePostObject::isPollVote($note)) {
            return $source !== null
                ? $this->pollVotes->ingest($activity, $note, $actor, $source, $fromRelay)
                : InboxItem::STATUS_IGNORED;
        }
        if (RemotePostObject::hasType($note['type'] ?? null, 'Question')
            && is_string($object) && ($note['id'] ?? null) !== $object) {
            return InboxItem::STATUS_IGNORED;
        }
        $postSource = is_string($object) ? null : $source;

        $note = $this->mergeActivityAudience($activity, $note);
        $note = $this->applyPersonalInboxTargetAudience($note, $inboxTarget);
        $note = $this->preserveDirectMessageMetadata($activity, $note);
        $note = $this->ensureNoteContent($activity, $note);

        $visibility = $this->noteUpserter->visibilityFromAudience($note);
        if ($fromRelay && $visibility !== Post::VISIBILITY_PUBLIC) {
            return InboxItem::STATUS_IGNORED;
        }

        $noteUri = $note['id'] ?? null;

        if (! is_string($noteUri) || $noteUri === '') {
            return InboxItem::STATUS_IGNORED;
        }

        // PeerTube e altri mettono Person+Group in attributedTo: il firmatario
        // deve essere uno degli autori dichiarati, non necessariamente l'unico.
        if (! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $actor->uri)) {
            return InboxItem::STATUS_IGNORED;
        }

        $authorUri = RemotePostObject::primaryAuthorUri($note['attributedTo'] ?? null, $actor->uri) ?? $actor->uri;
        $author = $authorUri === $actor->uri
            ? $actor
            : ($this->objects->resolveActor($authorUri) ?? $actor);

        $inReplyTo = RemotePostObject::inReplyToTarget($note);
        $parentPost = null;
        $parentComment = null;
        $parentEvent = null;
        $parentEventComment = null;
        $existingEventComment = $this->objects->resolveEventComment($noteUri);

        if ($inReplyTo !== null) {
            // I commenti federati sono Note; Article/Video/Page con inReplyTo
            // non li trattiamo come thread di risposta.
            if (RemotePostObject::hasType($note['type'] ?? null, 'Question')
                || ! RemotePostObject::hasType($note['type'] ?? null, 'Note')) {
                return InboxItem::STATUS_IGNORED;
            }

            $parentEventComment = $this->objects->resolveEventComment($inReplyTo);

            if ($parentEventComment !== null) {
                $parentEvent = $parentEventComment->event;
            } else {
                $parentEvent = $this->objects->resolveEvent($inReplyTo);
            }

            if ($parentEvent === null) {
                $parentComment = $this->objects->resolveComment($inReplyTo);
                $parentPost = $parentComment !== null ? null : $this->objects->resolvePost($inReplyTo);
            }

            if ($parentEvent === null && $parentComment === null && $parentPost === null
                && ! RemotePostObject::isExplicitDirectMessage($note)) {
                return InboxItem::STATUS_IGNORED;
            }
        }

        if ($existingEventComment !== null) {
            if ($existingEventComment->actor_id !== $author->id) {
                return InboxItem::STATUS_IGNORED;
            }

            $existingEventComment->loadMissing('event', 'parent');
            $parentEvent = $existingEventComment->event;
            $parentEventComment = $existingEventComment->parent;
        }

        if ($parentEvent !== null) {
            if (! $this->canStoreEventComment($note, $parentEvent, $inboxTarget)) {
                return InboxItem::STATUS_IGNORED;
            }

            $body = RemotePostObject::body($note);

            return DB::transaction(function () use ($note, $noteUri, $author, $body, $parentEvent, $parentEventComment) {
                $this->eventComments->ingest(
                    $note,
                    $noteUri,
                    $author,
                    $body,
                    $parentEvent,
                    $parentEventComment,
                );

                return InboxItem::STATUS_PROCESSED;
            });
        }

        if (! $this->isRelevant($author, $note, $parentPost, $parentComment, $inboxTarget, $fromRelay)) {
            return InboxItem::STATUS_IGNORED;
        }

        $body = RemotePostObject::body($note);

        if ($visibility === Post::VISIBILITY_DIRECT) {
            $body = $this->sanitizeDirectMessageBody($note, $body);
        }

        $publishedAt = ActivityPubTimestamp::parse(
            isset($note['published']) && is_string($note['published']) ? $note['published'] : null,
        );

        $conversationThreadParent = $this->resolveConversationThreadParent($note, $parentPost, $parentComment);

        if ($this->shouldStoreAsConversationMessage($note, $parentPost, $parentComment, $inboxTarget)) {
            return DB::transaction(function () use ($note, $noteUri, $author, $body, $publishedAt, $conversationThreadParent, $postSource) {
                $links = ObjectLink::messageReferences($note);
                $post = $this->noteUpserter->upsertPost(
                    $note,
                    $noteUri,
                    $author,
                    $body,
                    $publishedAt,
                    resolveQuote: $links === [],
                    notifyDirectMessage: false,
                    directMessageThreadParent: $conversationThreadParent,
                    source: $postSource,
                    trackDelivery: false,
                    receivedVia: PostReceivedVia::inbox($postSource),
                );
                if ($post === null) {
                    return InboxItem::STATUS_IGNORED;
                }

                if ($post->wasRecentlyCreated || $post->wasChanged()) {
                    $this->messageShares->sync($post, $author, $links, RemotePostObject::quoteUri($note));
                }
                if ($post->wasRecentlyCreated) {
                    $this->messageLinker->notifyRecipient($post, $author);
                }

                return InboxItem::STATUS_PROCESSED;
            });
        }

        $parent = $parentComment ?? $parentPost;
        if ($parent !== null) {
            $comment = $this->storeReply($activity, $note, $noteUri, $author, $body, $parent, $visibility, $source);
            if ($comment === null) {
                return InboxItem::STATUS_IGNORED;
            }
        } else {
            $post = $this->noteUpserter->upsertPost(
                $note, $noteUri, $author, $body, $publishedAt,
                source: $postSource, trackDelivery: false, receivedVia: PostReceivedVia::inbox($postSource),
            );
            if ($post === null) {
                return InboxItem::STATUS_IGNORED;
            }
            $this->communityIngester->attachRemotePost($post, $author, $note, $inboxTarget, $fromRelay);
        }

        return InboxItem::STATUS_PROCESSED;
    }

    /**
     * @param  array<string, mixed>  $activity
     * @param  array<string, mixed>  $note
     */
    private function storeReply(array $activity, array $note, string $uri, Actor $author, string $body, Post|Comment $parent, string $visibility, ?InboxItem $source): ?Comment
    {
        $publicReply = InboxReplyForwarder::isPublicVisibility($visibility);
        if (! $publicReply && InboxReplyForwarder::isPublicThread($parent)) {
            return null;
        }

        return DB::transaction(function () use ($activity, $note, $uri, $author, $body, $parent, $publicReply, $source): ?Comment {
            $comment = $this->noteUpserter->upsertComment(
                $note, $uri, $author, $body,
                $parent instanceof Post ? $parent : null,
                $parent instanceof Comment ? $parent : null,
            );
            if ($comment !== null && $source?->signature_valid && $publicReply) {
                $original = $activity['object'] ?? null;
                // A fetched representation can supply missing content, but cannot make
                // a restricted embedded document eligible for redistribution.
                if ($original === $comment->uri
                    || (is_array($original) && ($original['id'] ?? null) === $comment->uri
                        && InboxReplyForwarder::isPublicVisibility($this->noteUpserter->visibilityFromAudience(
                            $this->mergeActivityAudience($activity, $original),
                        )))) {
                    $this->replyForwarder->forward($activity, $author, $parent, $comment);
                }
            }

            return $comment;
        });
    }

    /**
     * Un messaggio privato federato va sempre in /messaggi, mai come commento
     * sotto un post pubblico (typical reply DM Mastodon con menzione + commento).
     *
     * @param  array<string, mixed>  $note
     */
    private function shouldStoreAsConversationMessage(array $note, ?Post $parentPost, ?Comment $parentComment, ?Actor $inboxTarget = null): bool
    {
        if ($inboxTarget !== null && $inboxTarget->isLocal() && $inboxTarget->isGroup()) {
            return false;
        }

        if ($this->addressesOnlyLocalGroups($note)) {
            return false;
        }

        if (RemotePostObject::isExplicitDirectMessage($note)) {
            return true;
        }

        if ($this->noteUpserter->visibilityFromAudience($note) === Post::VISIBILITY_DIRECT) {
            return true;
        }

        if ($this->isPersonalInboxDirectDelivery($note, $inboxTarget)) {
            return true;
        }

        if ($parentPost !== null) {
            if ($parentPost->conversation_id !== null || $parentPost->visibility === Post::VISIBILITY_DIRECT) {
                return true;
            }
        }

        if ($parentComment !== null) {
            $parentComment->loadMissing('post');
            $rootPost = $parentComment->post;

            if ($rootPost !== null && ($rootPost->conversation_id !== null || $rootPost->visibility === Post::VISIBILITY_DIRECT)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Post padre del thread chat da cui ereditare {@see Post::$conversation_id}.
     *
     * @param  array<string, mixed>  $note
     */
    private function resolveConversationThreadParent(array $note, ?Post $parentPost, ?Comment $parentComment): ?Post
    {
        if ($parentPost !== null) {
            return $parentPost;
        }

        if ($parentComment !== null) {
            $parentComment->loadMissing('post');

            return $parentComment->post;
        }

        $inReplyTo = RemotePostObject::inReplyToTarget($note);

        if ($inReplyTo === null) {
            return null;
        }

        return $this->objects->resolvePost($inReplyTo);
    }

    /**
     * Il fetch HTTP del documento Note puo' restituire JSON senza campi
     * Mastodon-only ({@code directMessage}, {@code inReplyToAtomUri}): li
     * recuperiamo dall'oggetto incorporato nell'attivita' Create.
     *
     * @param  array<string, mixed>  $activity
     * @param  array<string, mixed>  $note
     * @return array<string, mixed>
     */
    private function preserveDirectMessageMetadata(array $activity, array $note): array
    {
        $embedded = is_array($activity['object'] ?? null) ? $activity['object'] : [];

        if (! RemotePostObject::isExplicitDirectMessage($note) && RemotePostObject::isExplicitDirectMessage($embedded)) {
            $note['directMessage'] = $embedded['directMessage'];
        }

        foreach (['inReplyTo', 'inReplyToAtomUri'] as $field) {
            if (ActivityPubUri::id($note[$field] ?? null) === null
                && ActivityPubUri::id($embedded[$field] ?? null) !== null) {
                $note[$field] = $embedded[$field];
            }
        }

        return $note;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function resolveCreateObject(mixed $object): ?array
    {
        if (is_string($object) && $object !== '') {
            return $this->noteDocumentFetcher->fetch($object);
        }

        if (! is_array($object)) {
            return null;
        }

        if (RemotePostObject::isPostable($object['type'] ?? null)) {
            return $object;
        }

        $unwrapped = RemotePostObject::unwrap($object);

        if ($unwrapped !== null) {
            return $unwrapped;
        }

        if (is_string($object['id'] ?? null) && $object['id'] !== '') {
            return $this->noteDocumentFetcher->fetch($object['id']);
        }

        return null;
    }

    /**
     * Mastodon e altri server spesso inviano il Create con to/cc sull'attivita'
     * e una Note incorporata senza audience completa.
     *
     * @param  array<string, mixed>  $activity
     * @param  array<string, mixed>  $note
     * @return array<string, mixed>
     */
    private function mergeActivityAudience(array $activity, array $note): array
    {
        foreach (['to', 'cc'] as $field) {
            $noteValue = $note[$field] ?? null;
            $activityValue = $activity[$field] ?? null;

            if ($this->audienceFieldIsEmpty($noteValue) && ! $this->audienceFieldIsEmpty($activityValue)) {
                $note[$field] = $activityValue;
            }
        }

        return $note;
    }

    private function audienceFieldIsEmpty(mixed $value): bool
    {
        if ($value === null) {
            return true;
        }

        if (is_string($value)) {
            return $value === '';
        }

        return is_array($value) && $value === [];
    }

    /**
     * Recupera il testo mancante quando l'oggetto e' uno stub (typical DM
     * Mastodon). Per i direct message il fetch va firmato come destinatario
     * locale, altrimenti molti server non restituiscono {@code content}.
     *
     * @param  array<string, mixed>  $activity
     * @param  array<string, mixed>  $note
     * @return array<string, mixed>
     */
    private function ensureNoteContent(array $activity, array $note): array
    {
        if (RemotePostObject::hasRawContent($note)) {
            return $note;
        }

        $noteUri = $note['id'] ?? null;

        if (! is_string($noteUri) || $noteUri === '') {
            return $note;
        }

        $localRecipient = $this->resolveLocalRecipientFromAudience($note);
        $fetched = $this->noteDocumentFetcher->fetch($noteUri, $localRecipient);

        if ($fetched === null || ! RemotePostObject::hasRawContent($fetched)) {
            return $note;
        }

        return $this->mergeActivityAudience($activity, $fetched);
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function resolveLocalRecipientFromAudience(array $note): ?Actor
    {
        foreach (['to', 'cc'] as $field) {
            $value = $note[$field] ?? null;

            if (is_string($value) && $value !== '') {
                $actor = $this->localPersonActorForUri($value);

                if ($actor !== null) {
                    return $actor;
                }

                continue;
            }

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (! is_string($item) || $item === '') {
                    continue;
                }

                $actor = $this->localPersonActorForUri($item);

                if ($actor !== null) {
                    return $actor;
                }
            }
        }

        return null;
    }

    private function localPersonActorForUri(string $uri): ?Actor
    {
        if (! $this->isLocalActorUri($uri)) {
            return null;
        }

        $actor = Actor::query()->where('uri', $uri)->first();

        if ($actor === null || ! $actor->isLocal() || ! $actor->isPerson() || ! $actor->isActive()) {
            return null;
        }

        return $actor;
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function sanitizeDirectMessageBody(array $note, string $body): string
    {
        if (RemotePostObject::hasRawContent($note)) {
            return $body;
        }

        $trimmed = trim($body);

        if ($trimmed === '') {
            return $body;
        }

        $noteUri = is_string($note['id'] ?? null) ? trim($note['id']) : null;

        if ($noteUri !== null && $trimmed === $noteUri) {
            return '';
        }

        return $body;
    }

    /**
     * Un Create/Update remoto viene accettato solo se riguarda questa
     * istanza in modo concreto: l'autore e' seguito da un attore locale, la
     * Note e' una risposta a qualcosa che gia' conosciamo, oppure menziona
     * esplicitamente un attore locale. In caso contrario non ha nessun posto
     * dove comparire e verrebbe solo occupare spazio inutilmente.
     *
     * @param  array<string, mixed>  $note
     */
    private function isRelevant(Actor $author, array $note, ?Post $parentPost, ?Comment $parentComment, ?Actor $inboxTarget = null, bool $fromRelay = false): bool
    {
        if ($fromRelay) {
            return $this->noteUpserter->visibilityFromAudience($note) === Post::VISIBILITY_PUBLIC;
        }

        if ($parentPost !== null || $parentComment !== null) {
            return true;
        }

        if (RemotePostObject::hasType($note['type'] ?? null, 'Question') && is_string($note['id'] ?? null)) {
            $known = $this->objects->resolvePost($note['id']);
            if ($known !== null && $known->actor_id === $author->id && $known->isPublished()) {
                return true;
            }
        }

        if ($this->isPersonalInboxDirectDelivery($note, $inboxTarget)) {
            return true;
        }

        $hasLocalFollower = DB::table('follows')
            ->where('following_id', $author->id)
            ->where('status', 'accepted')
            ->whereIn('follower_id', function ($query) {
                $query->select('id')->from('actors')->where('is_local', true);
            })
            ->exists();

        if ($hasLocalFollower) {
            return true;
        }

        return $this->mentionsLocalActor($note) || $this->addressesLocalActor($note);
    }

    /** @param array<string, mixed> $note */
    private function canStoreEventComment(array $note, Event $event, ?Actor $inboxTarget): bool
    {
        if ($event->isDeleted()) {
            return false;
        }

        if (! Event::query()->whereKey($event->id)->visibleTo($inboxTarget)->exists()) {
            return false;
        }

        $visibility = $this->noteUpserter->visibilityFromAudience($note);

        // I commenti non hanno una audience locale propria: accettiamo solo
        // Note pubbliche/non elencate e lasciamo che sia il grant dell'evento
        // a stabilire chi puo' vederle. Una risposta diretta non deve mai
        // diventare visibile agli altri destinatari dello stesso evento.
        return in_array($visibility, [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED], true);
    }

    /**
     * Create consegnato all'inbox personale di un utente locale (es. messaggio
     * opzionale dopo un Reject federato): non e' un post pubblico da ignorare
     * solo perche' l'autore non e' ancora seguito in locale.
     *
     * @param  array<string, mixed>  $note
     */
    private function isPersonalInboxDirectDelivery(array $note, ?Actor $inboxTarget): bool
    {
        if ($inboxTarget === null || ! $inboxTarget->isLocal() || ! $inboxTarget->isPerson()) {
            return false;
        }

        if ($this->addressesPublicAudience($note)) {
            return false;
        }

        return true;
    }

    /**
     * Aggiunge il destinatario dell'inbox personale all'audience quando manca,
     * cosi' visibilita' DM e {@see DirectMessageLinker} trovano l'interlocutore.
     *
     * @param  array<string, mixed>  $note
     * @return array<string, mixed>
     */
    private function applyPersonalInboxTargetAudience(array $note, ?Actor $inboxTarget): array
    {
        if (! $this->isPersonalInboxDirectDelivery($note, $inboxTarget)) {
            return $note;
        }

        if ($this->noteAddressesActor($note, $inboxTarget)) {
            return $note;
        }

        $to = $note['to'] ?? null;

        if (is_string($to) && $to !== '') {
            $to = [$to];
        } elseif (! is_array($to)) {
            $to = [];
        }

        $to[] = $inboxTarget->uri;
        $note['to'] = array_values(array_unique($to));

        return $note;
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function noteAddressesActor(array $note, Actor $actor): bool
    {
        foreach (['to', 'cc'] as $field) {
            $value = $note[$field] ?? null;

            if (is_string($value) && $value === $actor->uri) {
                return true;
            }

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (is_string($item) && $item === $actor->uri) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function addressesPublicAudience(array $note): bool
    {
        foreach (['to', 'cc'] as $field) {
            $value = $note[$field] ?? null;

            if (is_string($value) && $this->isPublicAudienceUri($value)) {
                return true;
            }

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (is_string($item) && $this->isPublicAudienceUri($item)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isPublicAudienceUri(string $uri): bool
    {
        return in_array($uri, [
            NoteSerializer::PUBLIC_STREAM,
            'as:Public',
            'Public',
        ], true);
    }

    /**
     * Create indirizzato solo a Group locali (FEP-1b12 / Lemmy): non e' un DM.
     *
     * @param  array<string, mixed>  $note
     */
    private function addressesOnlyLocalGroups(array $note): bool
    {
        $uris = [];

        foreach (['to', 'cc', 'audience'] as $field) {
            $value = $note[$field] ?? null;

            if (is_string($value) && $value !== '') {
                $uris[] = $value;
            } elseif (is_array($value)) {
                foreach ($value as $item) {
                    if (is_string($item) && $item !== '') {
                        $uris[] = $item;
                    }
                }
            }
        }

        $uris = array_values(array_unique(array_filter(
            $uris,
            fn (string $uri): bool => ! $this->isPublicAudienceUri($uri) && ! str_ends_with($uri, '/followers'),
        )));

        if ($uris === []) {
            return false;
        }

        $groups = Actor::query()
            ->where('is_local', true)
            ->where('type', Actor::TYPE_GROUP)
            ->whereIn('uri', $uris)
            ->count();

        return $groups === count($uris);
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function addressesLocalActor(array $note): bool
    {
        foreach (['to', 'cc'] as $field) {
            $value = $note[$field] ?? null;

            if (is_string($value) && $value !== '' && $this->isLocalActorUri($value)) {
                return true;
            }

            if (! is_array($value)) {
                continue;
            }

            foreach ($value as $item) {
                if (is_string($item) && $item !== '' && $this->isLocalActorUri($item)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function isLocalActorUri(string $uri): bool
    {
        if (in_array($uri, [
            NoteSerializer::PUBLIC_STREAM,
            'as:Public',
            'Public',
        ], true)) {
            return false;
        }

        if (str_ends_with($uri, '/followers')) {
            return false;
        }

        return Actor::query()->where('uri', $uri)->where('is_local', true)->exists();
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function mentionsLocalActor(array $note): bool
    {
        $tags = is_array($note['tag'] ?? null) ? $note['tag'] : [];

        foreach ($tags as $tag) {
            if (! is_array($tag) || ($tag['type'] ?? null) !== 'Mention' || ! is_string($tag['href'] ?? null)) {
                continue;
            }

            if (Actor::query()->where('uri', $tag['href'])->where('is_local', true)->exists()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Impedisce a un trasportatore autorizzato di aggirare i blocchi di
     * dominio incorporando o referenziando contenuti di un'origine bloccata.
     */
    private function hasBlockedContentOrigin(mixed $value): bool
    {
        if (is_string($value)) {
            return $value !== '' && $this->domainBlocks->isBlockedUrl($value);
        }

        if (! is_array($value)) {
            return false;
        }

        foreach (['id', 'actor'] as $field) {
            foreach (RemotePostObject::actorUris($value[$field] ?? null) as $uri) {
                if ($this->domainBlocks->isBlockedUrl($uri)) {
                    return true;
                }
            }
        }

        foreach (RemotePostObject::actorUris($value['attributedTo'] ?? null) as $uri) {
            if ($this->domainBlocks->isBlockedUrl($uri)) {
                return true;
            }
        }

        return array_key_exists('object', $value)
            && $this->hasBlockedContentOrigin($value['object']);
    }

    /**
     * Estrae l'id da un "object" che, secondo la specifica ActivityStreams,
     * puo' indifferentemente essere una stringa (il solo id) o un oggetto
     * incorporato con un campo "id".
     */
    private function objectId(mixed $object): ?string
    {
        if (is_string($object) && $object !== '') {
            return $object;
        }

        if (is_array($object) && isset($object['id']) && is_string($object['id'])) {
            return $object['id'];
        }

        return null;
    }
}

<?php

namespace App\Federation\Replies;

use App\Application\Services\DeliverySource;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Fetch\FederationFetchSigner;
use App\Federation\Inbox\InboxReplyForwarder;
use App\Federation\Inbox\RemoteNoteUpserter;
use App\Federation\Inbox\RemotePostObject;
use App\Federation\Posts\RemoteReactionCountSync;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Support\ActivityPubTimestamp;
use App\Federation\Support\ActivityPubUri;
use App\Federation\Support\JsonLdLanguage;
use App\Infrastructure\Security\Http\SafeHttpClient;
use App\Infrastructure\Security\Http\SsrfViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Recupera le risposte pubbliche dalla collection "replies" di una Note
 * remota gia' in cache locale. Necessario perche' i commenti di terzi su
 * un post seguito arrivano in inbox solo se indirizzati a questa istanza.
 *
 * Dalla stessa Note (stesso GET, stesso TTL) aggiorna anche i contatori
 * likes/announces con {@code totalItems} di {@code likes} e {@code shares}:
 * se il totale non e' inline si dereferenzia al massimo una volta ciascuna
 * collection, senza paginare gli attori.
 *
 * Su Mastodon la prima pagina di "replies" contiene solo le auto-risposte
 * dell'autore (spesso vuota): le risposte di terzi stanno nelle pagine
 * successive (`next`), che vanno quindi seguite.
 */
final class RemoteRepliesFetcher
{
    private const MAX_ITEMS = 40;

    private const MAX_PAGES = 5;

    private const ACCEPT = 'application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"';

    public function __construct(
        private readonly SafeHttpClient $httpClient,
        private readonly RemoteNoteUpserter $noteUpserter,
        private readonly ObjectResolver $objects,
        private readonly FederationFetchSigner $fetchSigner,
    ) {}

    public function fetchReplies(Post $post, bool $force = false): void
    {
        if (! $post->isRemote() || blank($post->uri) || ! $post->isPublished()) {
            return;
        }

        $ttlHours = (int) config('openbook.federation.replies_cache_ttl_hours', 6);

        if (
            ! $force
            && $post->replies_fetched_at !== null
            && $post->replies_fetched_at->gt(Carbon::now()->subHours($ttlHours))
        ) {
            return;
        }

        // Aggiornato subito, prima della richiesta: un server remoto
        // irraggiungibile non deve rallentare ogni successivo caricamento.
        $post->forceFill(['replies_fetched_at' => now()])->saveQuietly();

        $signingActor = $this->fetchSigner->resolve();
        $note = $this->fetchDocument($post->uri, $signingActor);

        if ($note === null) {
            Log::channel('single')->info('federation.replies.note_unavailable', [
                'post_uri' => $post->uri,
            ]);

            return;
        }

        if (RemotePostObject::hasType($note['type'] ?? null, 'Question')) {
            if (($note['id'] ?? null) !== $post->uri
                || ! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $post->actor->uri)) {
                return;
            }
            $updated = $this->noteUpserter->upsertPost(
                $note, $post->uri, $post->actor, RemotePostObject::body($note),
                ActivityPubTimestamp::parse(is_string($note['published'] ?? null) ? $note['published'] : null, $post->published_at),
                notifyMentions: false,
                delivery: new DeliverySource('fetch'),
            );
            if ($updated === null) {
                return;
            }
        }

        $this->syncReactionTotals($post, $note, $signingActor);

        if (! RemotePostObject::hasType($note['type'] ?? null, 'Note') && ! RemotePostObject::hasType($note['type'] ?? null, 'Question')) {
            Log::channel('single')->info('federation.replies.note_unavailable', [
                'post_uri' => $post->uri,
            ]);

            return;
        }

        $items = $this->resolveRepliesItems($note['replies'] ?? null, $signingActor);

        Log::channel('single')->info('federation.replies.fetched', [
            'post_uri' => $post->uri,
            'items' => count($items),
        ]);

        $this->ingestItems($items, $post, $signingActor);
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function syncReactionTotals(Post $post, array $note, ?Actor $signingActor): void
    {
        $likesTotal = RemotePostObject::collectionTotalItems($note['likes'] ?? null)
            ?? $this->fetchCollectionTotal($note['likes'] ?? null, $signingActor);
        $sharesTotal = RemotePostObject::collectionTotalItems($note['shares'] ?? null)
            ?? $this->fetchCollectionTotal($note['shares'] ?? null, $signingActor);

        RemoteReactionCountSync::apply($post, $likesTotal, $sharesTotal);

        if ($likesTotal !== null || $sharesTotal !== null) {
            Log::channel('single')->info('federation.reactions.synced', [
                'post_uri' => $post->uri,
                'likes' => $likesTotal,
                'shares' => $sharesTotal,
            ]);
        }
    }

    private function fetchCollectionTotal(mixed $collection, ?Actor $signingActor): ?int
    {
        $url = RemotePostObject::collectionUrl($collection);

        if ($url === null) {
            return null;
        }

        $document = $this->fetchDocument($url, $signingActor);

        return $document === null ? null : RemotePostObject::collectionTotalItems($document);
    }

    /**
     * @return list<array<string, mixed>|string>
     */
    private function resolveRepliesItems(mixed $replies, ?Actor $signingActor): array
    {
        if ($replies === null) {
            return [];
        }

        $collected = [];
        $visited = [];
        $page = null;

        if (is_string($replies) && $replies !== '') {
            $page = $this->fetchDocument($replies, $signingActor);
        } elseif (is_array($replies)) {
            $direct = $this->pageItems($replies);
            $this->appendItems($collected, $direct);
            if (count($collected) >= self::MAX_ITEMS) {
                return array_values(array_slice($collected, 0, self::MAX_ITEMS));
            }

            $first = $replies['first'] ?? null;

            if (is_array($first)) {
                $page = $this->materializePage($first, $signingActor, $visited);
            } elseif (is_string($first) && $first !== '') {
                $page = $this->fetchDocument($first, $signingActor);
            } elseif ($direct === [] && $this->isCollectionType($replies['type'] ?? null)) {
                // Collection senza "first": prova a dereferenziare l'id
                // della collection stessa (tipico di alcuni server GtS).
                $collectionId = $replies['id'] ?? null;
                $page = (is_string($collectionId) && $collectionId !== '')
                    ? $this->fetchDocument($collectionId, $signingActor)
                    : null;
            }
        }

        $pages = 0;

        while ($page !== null && $pages < self::MAX_PAGES && count($collected) < self::MAX_ITEMS) {
            $pages++;
            $this->appendItems($collected, $this->pageItems($page));
            if (count($collected) >= self::MAX_ITEMS) {
                break;
            }

            $next = $page['next'] ?? $page['first'] ?? null;

            if (is_array($next)) {
                $page = $this->materializePage($next, $signingActor, $visited);

                continue;
            }

            if (! is_string($next) || $next === '' || isset($visited[$next])) {
                break;
            }

            $visited[$next] = true;
            $page = $this->fetchDocument($next, $signingActor);
        }

        return array_values(array_slice($collected, 0, self::MAX_ITEMS));
    }

    /**
     * Una CollectionPage puo' arrivare inline senza items (solo id): in quel
     * caso va scaricata dall'id prima di leggerla.
     *
     * @param  array<string, mixed>  $page
     * @param  array<string, true>  $visited
     * @return array<string, mixed>|null
     */
    private function materializePage(array $page, ?Actor $signingActor, array &$visited): ?array
    {
        if ($this->pageItems($page) !== []) {
            return $page;
        }

        $id = $page['id'] ?? null;

        if (! is_string($id) || $id === '' || isset($visited[$id])) {
            return $page;
        }

        $visited[$id] = true;
        $fetched = $this->fetchDocument($id, $signingActor);

        return $fetched ?? $page;
    }

    /**
     * @param  array<string, array<string, mixed>|string>  $collected
     * @param  list<array<string, mixed>|string>  $items
     */
    private function appendItems(array &$collected, array $items): void
    {
        foreach ($items as $item) {
            $id = ActivityPubUri::id($item);
            if ($id === null && is_array($item)) {
                $id = ActivityPubUri::id($item['object'] ?? null);
            }
            if ($id !== null) {
                $collected[ActivityPubUri::normalize($id)] ??= $item;
            }
        }
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<array<string, mixed>|string>
     */
    private function pageItems(array $document): array
    {
        $items = $document['orderedItems'] ?? $document['items'] ?? null;

        if (! is_array($items)) {
            return [];
        }

        return array_values(array_filter(
            $items,
            fn ($item) => is_array($item) || (is_string($item) && $item !== ''),
        ));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function fetchDocument(string $url, ?Actor $signingActor): ?array
    {
        try {
            $response = $this->httpClient->get($url, ['Accept' => self::ACCEPT], $signingActor);
        } catch (SsrfViolationException $exception) {
            Log::channel('single')->info('federation.replies.fetch_blocked', [
                'url' => $url,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        } catch (\Throwable $exception) {
            Log::channel('single')->info('federation.replies.fetch_error', [
                'url' => $url,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            Log::channel('single')->info('federation.replies.fetch_failed', [
                'url' => $url,
                'status' => $response->status,
            ]);

            return null;
        }

        return $response->json();
    }

    /** @param list<array<string, mixed>|string> $items */
    private function ingestItems(array $items, Post $post, ?Actor $signingActor): void
    {
        $notes = [];
        foreach ($items as $item) {
            $note = $this->fetchReplyNote($item, $post, $signingActor);
            if ($note !== null && ($id = ActivityPubUri::id($note['id'] ?? null)) !== null) {
                $notes[ActivityPubUri::normalize($id)] ??= $note;
            }
        }

        // A parent can appear after its children, including on another page.
        $ingest = function (string $id) use (&$ingest, &$notes, $post): void {
            $note = $notes[$id] ?? null;
            if ($note === null) {
                return;
            }
            unset($notes[$id]);

            $parent = RemotePostObject::inReplyToTarget($note);
            if ($parent !== null) {
                $ingest(ActivityPubUri::normalize($parent));
            }
            $this->ingestNote($note, $post);
        };

        foreach (array_keys($notes) as $id) {
            $ingest($id);
        }
    }

    private function fetchReplyNote(array|string $item, Post $post, ?Actor $signingActor): ?array
    {
        $note = is_string($item) ? $this->fetchDocument($item, $signingActor) : $item;

        if ($note === null) {
            Log::channel('single')->info('federation.replies.skip', [
                'post_uri' => $post->uri,
                'reason' => 'item_unavailable',
                'item' => is_string($item) ? $item : ($item['id'] ?? null),
            ]);

            return null;
        }

        if (RemotePostObject::hasType($note['type'] ?? null, 'Create') && is_array($note['object'] ?? null)) {
            return JsonLdLanguage::inherit($note['object'], $note);
        }

        return $note;
    }

    private function ingestNote(array $note, Post $post): void
    {
        if (! RemotePostObject::hasType($note['type'] ?? null, 'Note') || RemotePostObject::isPollVote($note)) {
            Log::channel('single')->info('federation.replies.skip', [
                'post_uri' => $post->uri,
                'reason' => 'not_a_note',
                'type' => $note['type'] ?? null,
                'item' => $note['id'] ?? null,
            ]);

            return;
        }

        $noteUri = is_string($note['id'] ?? null) ? $note['id'] : null;
        $inReplyTo = RemotePostObject::inReplyToTarget($note);
        $attributedTo = RemotePostObject::primaryAuthorUri($note['attributedTo'] ?? null);

        if ($noteUri === null || $noteUri === '' || $inReplyTo === null || $inReplyTo === '' || $attributedTo === null) {
            Log::channel('single')->info('federation.replies.skip', [
                'post_uri' => $post->uri,
                'reason' => 'missing_fields',
                'item' => $noteUri,
                'in_reply_to' => $inReplyTo,
                'attributed_to' => $attributedTo,
            ]);

            return;
        }

        // Commento locale gia' presente (/comments/{uuid} senza colonna uri):
        // non re-ingerire (evita UniqueConstraint creando un Actor "remoto"
        // omomorfo sul dominio locale).
        $existingComment = $this->objects->resolveComment($noteUri);

        if ($existingComment !== null) {
            $existingComment->loadMissing('actor');

            if ($existingComment->actor?->isLocal()) {
                Log::channel('single')->info('federation.replies.skip', [
                    'post_uri' => $post->uri,
                    'reason' => 'local_comment',
                    'item' => $noteUri,
                ]);

                return;
            }
        }

        $visibility = $this->noteUpserter->visibilityFromAudience($note);

        if (! InboxReplyForwarder::isPublicVisibility($visibility)) {
            Log::channel('single')->info('federation.replies.skip', [
                'post_uri' => $post->uri,
                'reason' => 'not_public',
                'item' => $noteUri,
                'visibility' => $visibility,
            ]);

            return;
        }

        // ObjectResolver riconosce anche alias locali (/@user, /users/user).
        $actor = $this->objects->resolveActor($attributedTo);

        if ($actor === null || $actor->isLocal() || ! $actor->isActive()) {
            Log::channel('single')->info('federation.replies.skip', [
                'post_uri' => $post->uri,
                'reason' => 'actor_unavailable',
                'item' => $noteUri,
                'attributed_to' => $attributedTo,
            ]);

            return;
        }

        $parent = $this->resolveParent($inReplyTo, $post);
        if ($parent === null) {
            Log::channel('single')->info('federation.replies.skip', [
                'post_uri' => $post->uri,
                'reason' => 'unrelated_in_reply_to',
                'item' => $noteUri,
                'in_reply_to' => $inReplyTo,
            ]);

            return;
        }

        $this->noteUpserter->upsertComment(
            $note,
            $noteUri,
            $actor,
            RemotePostObject::body($note),
            $parent instanceof Post ? $parent : null,
            $parent instanceof Comment ? $parent : null,
            notifyMentions: false,
        );
    }

    private function resolveParent(string $inReplyTo, Post $post): Post|Comment|null
    {
        if (ActivityPubUri::same($inReplyTo, (string) $post->uri)) {
            return $post;
        }

        $parentComment = $this->objects->resolveComment($inReplyTo);

        return $parentComment?->post_id === $post->id ? $parentComment : null;
    }

    private function isCollectionType(mixed $type): bool
    {
        return RemotePostObject::hasType($type, 'Collection')
            || RemotePostObject::hasType($type, 'OrderedCollection')
            || RemotePostObject::hasType($type, 'CollectionPage')
            || RemotePostObject::hasType($type, 'OrderedCollectionPage');
    }
}

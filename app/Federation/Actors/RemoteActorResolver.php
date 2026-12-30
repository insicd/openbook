<?php

namespace App\Federation\Actors;

use App\Application\Services\DomainBlockManager;
use App\Domain\Collections\Collection;
use App\Federation\Fetch\FederationFetchSigner;
use App\Federation\Inbox\RemoteCustomEmoji;
use App\Federation\Inbox\RemoteProfileFields;
use App\Federation\Support\ActivityPubTimestamp;
use App\Federation\Support\ActivityPubUri;
use App\Infrastructure\Security\Http\SafeHttpClient;
use App\Infrastructure\Security\Http\SsrfViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Recupera e mette in cache localmente un Actor remoto, riusando le tabelle
 * unificate "actors"/"actor_keys"/"actor_endpoints" gia' predisposte dal
 * Milestone 1 (distinte da quelle locali tramite "is_local = false"), invece
 * di introdurre una tabella di cache separata.
 *
 * Usato sia per verificare le firme HTTP in ingresso (serve la chiave
 * pubblica del mittente, Fase 3), sia per la ricerca federata di utenti e la
 * risoluzione degli attori citati da attivita' in ingresso/uscita (Fase 4).
 */
final class RemoteActorResolver
{
    public const ACTOR_TYPES = ['Person', 'Group', 'Service', 'Application', 'Organization'];

    private bool $resolvingMovedTo = false;

    private const MYSQL_TIMESTAMP_MIN_UNIX = 1;

    private const MYSQL_TIMESTAMP_MAX_UNIX = 2_147_483_647;

    public function __construct(
        private readonly SafeHttpClient $httpClient,
        private readonly DomainBlockManager $domainBlocks,
        private readonly FederationFetchSigner $fetchSigner,
    ) {}

    /**
     * Risolve l'Actor firmatario a partire dal keyId della Signature HTTP.
     *
     * Formati supportati:
     * - Mastodon / tipico: {@code https://host/users/alice#main-key}
     *   (frammento → URI Actor)
     * - tags.pub / activitypub-bot: {@code https://host/user/alice/publickey}
     *   (documento {@code CryptographicKey} con {@code owner} + {@code publicKeyPem})
     */
    public function resolveByKeyId(string $keyId, ?string $cachedOnlyActorUri = null): ?Actor
    {
        if ($this->domainBlocks->isBlockedUrl($keyId)) {
            return null;
        }

        if ($cachedOnlyActorUri !== null && $this->keyIdBelongsToActor($keyId, $cachedOnlyActorUri)) {
            return $this->resolveCachedActorForKeyId($keyId);
        }

        $fragmentOwnerUri = $this->fragmentOwnerUri($keyId);

        // keyId con frammento: e' l'URI Actor (caso Mastodon).
        if ($fragmentOwnerUri !== null) {
            return $this->resolveByUriForKey($fragmentOwnerUri);
        }

        // Dopo un Follow abbiamo gia' Actor + PEM dal documento Person.
        // Preferisci la cache: un GET firmato verso …/publickey su tags.pub
        // puo' tornare 400 (Signature non verificabile su risorse pubbliche)
        // e far fallire altrimenti l'Accept del follow-back.
        $cachedOwner = $this->resolveCachedOwnerForKeyId($keyId);

        if ($cachedOwner !== null) {
            return $cachedOwner;
        }

        // keyId senza frammento: CryptographicKey (tags.pub) o, raro, URI Actor.
        // true = rifiuto definitivo (es. owner su altro host): niente fallback.
        $fromKeyDocument = $this->resolveFromKeyDocumentUrl($keyId);

        if ($fromKeyDocument === false) {
            return null;
        }

        if ($fromKeyDocument !== null) {
            return $fromKeyDocument;
        }

        $ownerUri = $this->guessOwnerUriFromKeyId($keyId);

        if ($ownerUri !== null) {
            return $this->resolveByUriForKey($ownerUri);
        }

        return $this->resolveByUriForKey($keyId);
    }

    /**
     * La navigazione puo' usare un Actor cached senza chiave; l'autenticazione
     * no. Se resolveByUri restituisce una cache incompleta, forza un singolo
     * recupero senza attendere la scadenza del TTL.
     */
    private function resolveByUriForKey(string $actorUri): ?Actor
    {
        $actor = $this->resolveByUri($actorUri);

        if ($actor === null) {
            return null;
        }

        $actor->loadMissing('key');

        if ($actor->key !== null && filled($actor->key->public_key)) {
            return $actor;
        }

        return $this->refresh($actor) ?? $actor;
    }

    private function keyIdBelongsToActor(string $keyId, string $actorUri): bool
    {
        $ownerUri = $this->fragmentOwnerUri($keyId) ?? $this->guessOwnerUriFromKeyId($keyId);

        return $ownerUri !== null
            && ActivityPubUri::same($ownerUri, $actorUri);
    }

    /**
     * Risolve una chiave gia' nota senza contattare il server remoto. Usato
     * dalle Delete Actor, che possono arrivare quando l'URI e' gia' 404/410.
     */
    public function resolveCachedActorForKeyId(string $keyId): ?Actor
    {
        if ($this->domainBlocks->isBlockedUrl($keyId)) {
            return null;
        }

        $ownerUri = $this->fragmentOwnerUri($keyId)
            ?? $this->guessOwnerUriFromKeyId($keyId)
            ?? $keyId;

        $actor = Actor::query()
            ->where('uri', $ownerUri)
            ->with(['key', 'endpoints'])
            ->first();

        if ($actor === null || $actor->key === null || blank($actor->key->public_key)) {
            return null;
        }

        return $actor;
    }

    /**
     * Nei keyId Mastodon il frammento identifica la chiave e la parte che lo
     * precede e' l'URI dell'Actor proprietario.
     */
    private function fragmentOwnerUri(string $keyId): ?string
    {
        $withoutFragment = ActivityPubUri::withoutFragment($keyId);

        return $withoutFragment === $keyId ? null : $withoutFragment;
    }

    /**
     * Se il keyId segue il pattern activitypub-bot {@code …/publickey} e
     * l'owner e' gia' in cache con una PEM, riusala senza rete.
     */
    private function resolveCachedOwnerForKeyId(string $keyId): ?Actor
    {
        $ownerUri = $this->guessOwnerUriFromKeyId($keyId);

        if ($ownerUri === null) {
            return null;
        }

        $actor = Actor::query()
            ->where('uri', $ownerUri)
            ->where('is_local', false)
            ->with(['key', 'endpoints'])
            ->first();

        if ($actor === null || $actor->key === null || blank($actor->key->public_key)) {
            return null;
        }

        return $actor;
    }

    /**
     * Deriva l'URI Actor da un keyId standalone noto (tags.pub / activitypub-bot).
     */
    private function guessOwnerUriFromKeyId(string $keyId): ?string
    {
        if (preg_match('#^(https?://.+)/publickey$#i', $keyId, $matches) === 1) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Recupera un documento all'URL del keyId: se e' un CryptographicKey,
     * risolve l'Actor "owner" e aggiorna la chiave pubblica in cache.
     *
     * @return Actor|false|null Actor se risolto; false se il documento e'
     *                          un CryptographicKey rifiutato (stop); null se
     *                          il fetch non ha prodotto una chiave usabile
     *                          (il chiamante puo' tentare altri fallback).
     */
    private function resolveFromKeyDocumentUrl(string $keyId): Actor|false|null
    {
        try {
            // Le chiavi pubbliche sono risorse pubbliche: niente authorized
            // fetch. tags.pub / activitypub-bot rispondono 400 ai GET firmati
            // non verificabili invece di servire il documento.
            $response = $this->httpClient->get($keyId, [
                'Accept' => 'application/activity+json, application/ld+json; profile="https://www.w3.org/ns/activitystreams"',
            ]);
        } catch (SsrfViolationException $exception) {
            Log::channel('single')->info('federation.key_fetch_blocked', [
                'key_id' => $keyId,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        } catch (\Throwable $exception) {
            Log::channel('single')->info('federation.key_fetch_failed', [
                'key_id' => $keyId,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $document = $response->json();

        if (! is_array($document)) {
            return null;
        }

        if ($this->isCryptographicKeyDocument($document, $keyId)) {
            return $this->resolveActorFromCryptographicKey($document, $keyId) ?? false;
        }

        // Documento CryptographicKey presente ma non accettabile (es. owner
        // su altro host): non tentare euristiche sull'owner dal path.
        if ($this->looksLikeRejectedCryptographicKey($document, $keyId)) {
            return false;
        }

        // Alcuni server rispondono all'URL della chiave con l'Actor che la
        // incorpora (publicKey.id == keyId).
        if ($this->isValidActorDocument($document, (string) ($document['id'] ?? ''))
            && is_string($document['publicKey']['id'] ?? null)
            && $document['publicKey']['id'] === $keyId
        ) {
            return $this->applyRemoteDocument($document, (string) $document['id']);
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function looksLikeRejectedCryptographicKey(array $document, string $keyId): bool
    {
        $id = $document['id'] ?? null;
        $owner = $document['owner'] ?? null;
        $pem = $document['publicKeyPem'] ?? null;
        $type = $document['type'] ?? null;

        if ($type !== null && $type !== 'CryptographicKey') {
            return false;
        }

        if (! is_string($id) || $id !== $keyId) {
            return false;
        }

        return is_string($owner) && $owner !== '' && is_string($pem) && $pem !== '';
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function isCryptographicKeyDocument(array $document, string $keyId): bool
    {
        $id = $document['id'] ?? null;
        $owner = $document['owner'] ?? null;
        $pem = $document['publicKeyPem'] ?? null;
        $type = $document['type'] ?? null;

        if (! is_string($id) || $id !== $keyId) {
            return false;
        }

        if (! is_string($owner) || $owner === '' || ! is_string($pem) || $pem === '') {
            return false;
        }

        // type assente o CryptographicKey (activitypub-bot / W3C security vocabulary).
        if ($type !== null && $type !== 'CryptographicKey') {
            return false;
        }

        $keyHost = parse_url($keyId, PHP_URL_HOST);
        $ownerHost = parse_url($owner, PHP_URL_HOST);

        if (! is_string($keyHost) || ! is_string($ownerHost) || strcasecmp($keyHost, $ownerHost) !== 0) {
            return false;
        }

        return true;
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function resolveActorFromCryptographicKey(array $document, string $keyId): ?Actor
    {
        $owner = (string) $document['owner'];
        $pem = (string) $document['publicKeyPem'];

        $actor = $this->resolveByUri($owner);

        if ($actor === null) {
            return null;
        }

        ActorKey::query()->updateOrCreate(
            ['actor_id' => $actor->id],
            ['public_key' => $pem]
        );

        Log::channel('single')->debug('federation.key_resolved_from_cryptographic_key', [
            'key_id' => $keyId,
            'owner' => $owner,
            'actor_id' => $actor->id,
        ]);

        return $actor->fresh(['key', 'endpoints']);
    }

    /**
     * Risolve un Actor a partire dal suo URI ActivityPub, usando la cache
     * locale finche' non e' scaduta ({@see config('openbook.federation.actor_cache_ttl_hours')}).
     * forceRefresh richiede un fetch riuscito e l'id richiesto esatto, senza
     * fallback alla cache: usato per verificare gli alias di un Move.
     */
    public function resolveByUri(string $actorUri, bool $forceRefresh = false): ?Actor
    {
        if ($this->domainBlocks->isBlockedUrl($actorUri)) {
            return null;
        }

        // Mai trattare il dominio locale come remoto: evita UniqueConstraint su
        // (preferred_username, domain) quando in replies ricompare un commento
        // nostro e l'URI in cache e' ancora un alias legacy (/@user).
        if ($this->isLocalDomainUri($actorUri)) {
            return null;
        }

        $existing = Actor::query()->where('uri', $actorUri)->with(['key', 'endpoints'])->first();

        // Un URI che punta a un Actor locale non e' un attore remoto
        // legittimo: non lo si recupera ne' lo si tratta come tale.
        if ($existing !== null && $existing->is_local) {
            return null;
        }

        if ($forceRefresh) {
            return $this->fetchAndStore($actorUri, requireExactId: true);
        }

        $ttlHours = (int) config('openbook.federation.actor_cache_ttl_hours', 24);

        if ($existing !== null
            && $existing->last_fetched_at !== null
            && $existing->last_fetched_at->gt(Carbon::now()->subHours($ttlHours))) {
            return $existing;
        }

        return $this->fetchAndStore($actorUri) ?? $existing;
    }

    public function resolveAddress(string $address, bool $forceRefresh = false): ?Actor
    {
        $address = trim($address);
        if (strlen($address) > 2048) {
            return null;
        }
        if (filter_var($address, FILTER_VALIDATE_URL) !== false
            && in_array(strtolower((string) parse_url($address, PHP_URL_SCHEME)), ['http', 'https'], true)
            && parse_url($address, PHP_URL_USER) === null && parse_url($address, PHP_URL_PASS) === null) {
            return $this->resolveByUri($address, $forceRefresh);
        }
        if (preg_match('~^(?:acct:)?@?[^@\s/:?#]+@[^@\s/?#]+$~uD', $address) === 1) {
            return $this->resolveByHandle($address, $forceRefresh);
        }

        return null;
    }

    private function isLocalDomainUri(string $uri): bool
    {
        $host = parse_url($uri, PHP_URL_HOST);
        $domain = (string) config('openbook.domain');

        if (! is_string($host) || $domain === '') {
            return false;
        }

        $domainHost = parse_url('//'.$domain, PHP_URL_HOST);

        if (! is_string($domainHost) || $domainHost === '') {
            $domainHost = $domain;
        }

        return strcasecmp($host, $domainHost) === 0;
    }

    /**
     * Risolve un indirizzo federato "utente@dominio" (con o senza "acct:" o
     * "@" iniziale) tramite WebFinger sul dominio remoto, poi recupera e
     * mette in cache l'Actor indicato dal link "self" (Fase 4: ricerca
     * remota). Restituisce null se l'indirizzo e' malformato, il dominio non
     * risponde, o l'account non esiste.
     */
    public function resolveByHandle(string $handle, bool $forceRefresh = false): ?Actor
    {
        $handle = ltrim(trim($handle), '@');

        if (str_starts_with($handle, 'acct:')) {
            $handle = substr($handle, 5);
        }

        $parts = explode('@', $handle, 2);

        if (count($parts) !== 2 || $parts[0] === '' || $parts[1] === '') {
            return null;
        }

        [$username, $domain] = $parts;

        if ($this->domainBlocks->isBlockedHost($domain)) {
            return null;
        }

        if (strcasecmp($domain, (string) config('openbook.domain')) === 0) {
            // E' un handle locale: nessuna richiesta remota, lo risolve il
            // chiamante direttamente sulla tabella "actors" locale.
            return null;
        }

        $webfingerUrl = sprintf(
            'https://%s/.well-known/webfinger?resource=%s',
            $domain,
            urlencode('acct:'.$username.'@'.$domain)
        );

        try {
            $response = $this->httpClient->get($webfingerUrl, ['Accept' => 'application/jrd+json, application/json']);
        } catch (SsrfViolationException $exception) {
            Log::channel('single')->info('federation.webfinger_lookup_blocked', [
                'handle' => $username.'@'.$domain,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        } catch (\Throwable $exception) {
            Log::channel('single')->info('federation.webfinger_lookup_failed', [
                'handle' => $username.'@'.$domain,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $document = $response->json();
        $selfUri = $this->extractSelfLink($document);

        if ($selfUri === null) {
            return null;
        }

        return $this->resolveByUri($selfUri, $forceRefresh);
    }

    /**
     * @param  array<string, mixed>|null  $document
     */
    private function extractSelfLink(?array $document): ?string
    {
        if ($document === null || ! isset($document['links']) || ! is_array($document['links'])) {
            return null;
        }

        foreach ($document['links'] as $link) {
            if (! is_array($link) || ($link['rel'] ?? null) !== 'self'
                || ! is_string($link['href'] ?? null) || trim($link['href']) === ''
                || ! is_string($link['type'] ?? null)) {
                continue;
            }

            $type = $link['type'];
            if (str_contains($type, 'activity+json') || str_contains($type, 'ld+json')) {
                return $link['href'];
            }
        }

        return null;
    }

    /**
     * Forza un nuovo recupero ignorando la cache: usato quando la verifica
     * della firma fallisce e la chiave remota potrebbe essere stata ruotata
     * (un solo tentativo, per evitare cicli infiniti, come richiesto dal
     * design della Fase 3).
     */
    public function refresh(Actor $actor): ?Actor
    {
        if ($actor->is_local) {
            return null;
        }

        return $this->fetchAndStore($actor->uri);
    }

    private function fetchAndStore(string $actorUri, bool $requireExactId = false): ?Actor
    {
        if (Actor::query()->where('uri', $actorUri)->where('is_local', true)->exists()) {
            return null;
        }

        try {
            $response = $this->httpClient->get($actorUri, [
                'Accept' => 'application/activity+json',
            ], $this->fetchSigner->resolve());
        } catch (SsrfViolationException $exception) {
            Log::channel('single')->warning('federation.actor_fetch_blocked', [
                'uri' => $actorUri,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        } catch (\Throwable $exception) {
            Log::channel('single')->info('federation.actor_fetch_failed', [
                'uri' => $actorUri,
                'reason' => $exception->getMessage(),
            ]);

            return null;
        }

        if (! $response->successful()) {
            return null;
        }

        $document = $response->json();

        if (! is_array($document)) {
            return null;
        }

        if ($requireExactId) {
            return $this->applyRemoteDocument($document, $actorUri);
        }

        return $this->applyFetchedActorDocument($document, $actorUri);
    }

    /**
     * Alias sullo stesso host (es. Mastodon `/@utente` → `/users/utente`):
     * il documento e' valido, l'id canonico differisce dall'URL richiesto.
     *
     * @param  array<string, mixed>  $document
     */
    private function applyFetchedActorDocument(array $document, string $requestedUri): ?Actor
    {
        $documentId = $document['id'] ?? null;

        if (is_string($documentId)
            && $documentId !== $requestedUri
            && $this->sameHttpHost($documentId, $requestedUri)
            && $this->isValidActorDocument($document, $documentId)
        ) {
            return $this->applyRemoteDocument($document, $documentId);
        }

        return $this->applyRemoteDocument($document, $requestedUri);
    }

    /**
     * Applica un documento gia' recuperato durante la risoluzione di un URL,
     * evitando un secondo GET quando il chiamante deve distinguerlo da altri
     * oggetti ActivityStreams (per esempio un Event).
     *
     * @param  array<string, mixed>|null  $document
     */
    public function resolveFetchedDocument(?array $document, string $requestedUri): ?Actor
    {
        $documentUri = is_string($document['id'] ?? null) ? $document['id'] : null;

        if ($document === null
            || $this->domainBlocks->isBlockedUrl($requestedUri)
            || $this->isLocalDomainUri($requestedUri)
            || ($documentUri !== null && $this->isLocalDomainUri($documentUri))) {
            return null;
        }

        return $this->applyFetchedActorDocument($document, $requestedUri);
    }

    private function sameHttpHost(string $left, string $right): bool
    {
        $leftHost = parse_url($left, PHP_URL_HOST);
        $rightHost = parse_url($right, PHP_URL_HOST);

        return is_string($leftHost)
            && is_string($rightHost)
            && strcasecmp($leftHost, $rightHost) === 0;
    }

    /**
     * Salva (creando o aggiornando) un Actor remoto a partire da un
     * documento Person/Group gia' disponibile, senza doverlo recuperare via
     * HTTP: usato sia dopo un fetch riuscito da {@see fetchAndStore()}, sia
     * da chi elabora un'attivita' "Update" in ingresso, il cui "object" e'
     * gia' il documento completo dell'Actor che l'ha inviata. "$expectedUri"
     * e' sempre l'identita' gia' verificata per altra via (l'URI richiesto
     * via HTTP, oppure l'Actor la cui firma sull'attivita' e' stata
     * validata): il documento viene scartato se dichiara un id diverso, cosi'
     * nessuno puo' spacciarsi per un Actor differente da quello per cui si e'
     * autenticato.
     *
     * @param  array<string, mixed>|null  $document
     */
    public function applyRemoteDocument(?array $document, string $expectedUri, bool $fromInboxUpdate = false): ?Actor
    {
        if (! $this->isValidActorDocument($document, $expectedUri)) {
            return null;
        }

        if (Actor::query()->where('uri', $expectedUri)->where('is_local', true)->exists()) {
            return null;
        }

        $movedTo = $this->resolveMovedTo((string) $document['id'], $this->actorCollectionUrl($document, 'movedTo'));

        return DB::transaction(function () use ($document, $movedTo, $fromInboxUpdate): Actor {
            $uri = (string) $document['id'];
            $host = (string) (parse_url($uri, PHP_URL_HOST) ?: '');

            $attributes = [
                'type' => match ($document['type'] ?? null) {
                    'Group' => Actor::TYPE_GROUP,
                    'Application', 'Service' => Actor::TYPE_APPLICATION,
                    default => Actor::TYPE_PERSON,
                },
                'is_local' => false,
                'preferred_username' => $this->normalizeRemotePreferredUsername(
                    isset($document['preferredUsername']) ? (string) $document['preferredUsername'] : null,
                    $host,
                ),
                'domain' => $host,
                'uri' => $uri,
                'name' => isset($document['name']) ? (string) $document['name'] : null,
                'summary' => isset($document['summary']) ? (string) $document['summary'] : null,
                'links' => RemoteProfileFields::extract($document),
                'can_collect' => $this->collectPolicy($document),
                'also_known_as' => $this->documentAliases($document),
                'custom_emojis' => RemoteCustomEmoji::extract($document) ?: null,
                'icon_url' => $this->extractImageUrl($document['icon'] ?? null),
                'image_url' => $this->extractImageUrl($document['image'] ?? null),
                'manually_approves_followers' => (bool) ($document['manuallyApprovesFollowers'] ?? false),
                'discoverable' => self::documentBoolean($document, 'discoverable', true),
                'indexable' => self::documentBoolean($document, 'indexable', false),
                'memorial' => self::documentBoolean($document, 'memorial', false),
                'remote_suspended' => self::documentBoolean($document, 'suspended', false),
                'last_fetched_at' => now(),
            ];

            $publishedAt = $this->documentPublishedAt($document);

            if ($publishedAt !== null) {
                $attributes['published_at'] = $publishedAt;
            }

            $followersCount = $this->documentCount($document, 'followersCount');
            $followingCount = $this->documentCount($document, 'followingCount');

            if ($followersCount !== null) {
                $attributes['followers_count'] = $followersCount;
            }

            if ($followingCount !== null) {
                $attributes['following_count'] = $followingCount;
            }

            $actor = Actor::query()->firstOrCreate(['uri' => $uri], $attributes + ['status' => Actor::STATUS_ACTIVE]);
            // Profile discovery is informational; only the Move handler notifies followers.
            if (array_key_exists('movedTo', $document) && $document['movedTo'] === null) {
                $attributes['moved_to_actor_id'] = null;
            } elseif ($actor->moved_to_actor_id === null && $movedTo !== null) {
                $attributes['moved_to_actor_id'] = $movedTo->id;
            }
            $actor->fill($attributes)->save();

            ActorKey::query()->updateOrCreate(
                ['actor_id' => $actor->id],
                ['public_key' => (string) $document['publicKey']['publicKeyPem']]
            );

            $featured = $this->actorCollectionUrl($document, 'featured');
            if ($actor->endpoints?->featured !== $featured) {
                $actor->forceFill(['featured_post_ids' => null, 'featured_fetched_at' => null])->saveQuietly();
            }
            $featuredCollections = $this->actorCollectionUrl($document, 'featuredCollections');
            if ($actor->endpoints?->featured_collections !== $featuredCollections) {
                $actor->forceFill(['featured_collections_fetched_at' => $featuredCollections === null ? now() : null])->saveQuietly();
                if ($featuredCollections === null) {
                    Collection::query()->where('actor_id', $actor->id)->whereNotNull('remote_uri')->delete();
                }
            } elseif ($featuredCollections === null && $actor->featured_collections_fetched_at === null) {
                $actor->forceFill(['featured_collections_fetched_at' => now()])->saveQuietly();
            }

            // An inbox Update can be partial. Only a fetched actor can establish absence of the policy.
            $declaresFeaturePolicy = $this->declaresFeaturePolicy($document);
            $featurePolicy = ! $fromInboxUpdate || $declaresFeaturePolicy === true
                ? ['declares_feature_policy' => $declaresFeaturePolicy]
                : [];

            ActorEndpoint::query()->updateOrCreate(
                ['actor_id' => $actor->id],
                [
                    'inbox' => isset($document['inbox']) ? (string) $document['inbox'] : null,
                    'outbox' => isset($document['outbox']) ? (string) $document['outbox'] : null,
                    'events' => $this->actorCollectionUrl($document, 'events'),
                    'featured' => $featured,
                    'featured_collections' => $featuredCollections,
                    'followers' => isset($document['followers']) ? (string) $document['followers'] : null,
                    'following' => isset($document['following']) ? (string) $document['following'] : null,
                    'shared_inbox' => isset($document['endpoints']['sharedInbox']) ? (string) $document['endpoints']['sharedInbox'] : null,
                ] + $featurePolicy,
            );

            return $actor->fresh(['key', 'endpoints']);
        });
    }

    public function resolveMovedTo(string $sourceUri, ?string $uri, bool $forceRefresh = false): ?Actor
    {
        if ($this->resolvingMovedTo || $uri === null || strlen($uri) > 2048
            || filter_var($uri, FILTER_VALIDATE_URL) === false
            || ! in_array(strtolower((string) parse_url($uri, PHP_URL_SCHEME)), ['http', 'https'], true)
            || ActivityPubUri::same($uri, $sourceUri)
            || $this->isLocalDomainUri($uri) || $this->domainBlocks->isBlockedUrl($uri)
        ) {
            return null;
        }

        // Resolve only the declared destination, never recursively follow a chain.
        $this->resolvingMovedTo = true;
        try {
            $target = $forceRefresh
                ? $this->resolveByUri($uri, forceRefresh: true)
                : (Actor::query()->where('uri', $uri)->first() ?? $this->resolveByUri($uri));
        } finally {
            $this->resolvingMovedTo = false;
        }

        return $target !== null && ! $target->isLocal() && $target->isActive()
            && ! $target->isRemotelySuspended()
            && ($target->isPerson() || $target->isApplication())
            && ActivityPubUri::same($target->uri, $uri)
            && $this->domainBlocks->isBlockedUrl($target->uri) === false
            && $target->moved_to_actor_id === null
            ? $target
            : null;
    }

    /**
     * @param  array<string, mixed>  $document
     * @return list<string>
     */
    private function documentAliases(array $document): array
    {
        $aliases = $document['alsoKnownAs'] ?? [];
        if (! is_array($aliases) || ! array_is_list($aliases)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_slice($aliases, 0, 100),
            static fn ($uri): bool => is_string($uri)
                && strlen($uri) <= 2048
                && filter_var($uri, FILTER_VALIDATE_URL) !== false
                && in_array(strtolower((string) parse_url($uri, PHP_URL_SCHEME)), ['http', 'https'], true)
        )));
    }

    /** @param array<string, mixed> $document */
    private function collectPolicy(array $document): ?string
    {
        $policy = $document['interactionPolicy']['canCollect'] ?? null;
        if ($policy === null) {
            return null;
        }
        if (is_bool($policy)) {
            return $policy ? 'everyone' : 'nobody';
        }
        $approved = is_array($policy) ? ($policy['automaticApproval'] ?? []) : [];
        $approved = is_array($approved) && array_is_list($approved) ? $approved : [$approved];
        $approvedUris = array_map(fn ($value) => is_array($value) ? ($value['id'] ?? null) : $value, $approved);
        foreach ($approvedUris as $uri) {
            if (in_array($uri, ['https://www.w3.org/ns/activitystreams#Public', 'as:Public', 'Public'], true)) {
                return 'everyone';
            }
        }
        $followers = $this->actorCollectionUrl($document, 'followers');

        return $followers !== null && in_array($followers, $approvedUris, true) ? 'followers' : 'nobody';
    }

    private function declaresFeaturePolicy(array $document): ?bool
    {
        $policies = array_intersect_key($document, array_flip([
            'interactionPolicy', 'gts:interactionPolicy', 'https://gotosocial.org/ns#interactionPolicy',
        ]));
        $known = true;
        foreach ($policies as $policy) {
            if (! is_array($policy)) {
                $known = false;

                continue;
            }

            foreach (array_is_list($policy) ? $policy : [$policy] as $entry) {
                if (! is_array($entry)) {
                    $known = false;
                } elseif (array_key_exists('canFeature', $entry) || array_key_exists('https://w3id.org/fep/7aa9#canFeature', $entry)) {
                    return true;
                }
            }
        }

        return $known ? false : null;
    }

    private function actorCollectionUrl(array $document, string $name): ?string
    {
        $value = $document[$name] ?? $document['http://joinmastodon.org/ns#'.$name] ?? ($document['endpoints'][$name] ?? null);
        if (is_array($value)) {
            $value = $value['id'] ?? $value['@id'] ?? null;
        }

        if (! is_string($value) || filter_var($value, FILTER_VALIDATE_URL) === false) {
            return null;
        }

        $scheme = strtolower((string) parse_url($value, PHP_URL_SCHEME));

        return in_array($scheme, ['http', 'https'], true) ? $value : null;
    }

    /**
     * @param  array<string, mixed>|null  $document
     */
    private function isValidActorDocument(?array $document, string $expectedUri): bool
    {
        if ($document === null || ! isset($document['id'], $document['type']) || ! is_string($document['id'])) {
            return false;
        }

        // Il documento deve auto-dichiararsi con lo stesso URI richiesto:
        // impedisce a un host di "impersonare" un Actor altrui.
        if ($document['id'] !== $expectedUri) {
            return false;
        }

        if (! in_array($document['type'], self::ACTOR_TYPES, true)) {
            return false;
        }

        return isset($document['publicKey']['publicKeyPem'])
            && is_string($document['publicKey']['publicKeyPem'])
            && $document['publicKey']['publicKeyPem'] !== '';
    }

    /**
     * ActivityPub non limita la lunghezza di preferredUsername; blog WordPress
     * usano spesso l'host intero. Gli account locali restano vincolati a 32
     * caratteri in fase di registrazione.
     */
    private function normalizeRemotePreferredUsername(?string $preferredUsername, string $host): string
    {
        $username = trim((string) ($preferredUsername ?? ''));

        if ($username === '') {
            $username = $host;
        }

        return mb_substr($username, 0, 255);
    }

    /**
     * Flag booleani Mastodon / FEP-5feb: forma compatta (`indexable`) o IRI
     * espanso. Assenza di `indexable` = false (FEP-5feb); assenza di
     * `discoverable` = true (opt-out, come la directory Mastodon).
     *
     * @param  array<string, mixed>  $document
     */
    private function documentBoolean(array $document, string $name, bool $default): bool
    {
        $iri = 'http://joinmastodon.org/ns#'.$name;

        if (array_key_exists($name, $document)) {
            return $this->coerceBoolean($document[$name], $default);
        }

        if (array_key_exists($iri, $document)) {
            return $this->coerceBoolean($document[$iri], $default);
        }

        return $default;
    }

    /**
     * Data di iscrizione dichiarata dall'istanza remota. Mastodon, Pixelfed,
     * Lemmy e Openbook stesso usano ActivityPub {@code published}; alcuni
     * server la serializzano in JSON-LD espanso ({@code @value} o IRI
     * activitystreams#published) o come {@code createdAt}.
     *
     * @param  array<string, mixed>  $document
     */
    private function documentPublishedAt(array $document): ?Carbon
    {
        foreach ([
            'published',
            'https://www.w3.org/ns/activitystreams#published',
            'http://www.w3.org/ns/activitystreams#published',
            'createdAt',
            'created',
        ] as $key) {
            if (! array_key_exists($key, $document)) {
                continue;
            }

            $parsed = $this->coerceTimestamp($document[$key]);

            if ($parsed !== null) {
                return $parsed;
            }
        }

        return null;
    }

    private function coerceTimestamp(mixed $value): ?Carbon
    {
        if (is_array($value)) {
            if (array_key_exists('@value', $value)) {
                return $this->coerceTimestamp($value['@value']);
            }

            if ($value !== [] && array_is_list($value)) {
                return $this->coerceTimestamp($value[0]);
            }

            return null;
        }

        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            $timestamp = ActivityPubTimestamp::parse($value);
        } catch (\Throwable) {
            return null;
        }

        $unixTimestamp = $timestamp->getTimestamp();

        if ($unixTimestamp < self::MYSQL_TIMESTAMP_MIN_UNIX || $unixTimestamp > self::MYSQL_TIMESTAMP_MAX_UNIX) {
            return null;
        }

        return $timestamp;
    }

    /**
     * Conteggio opzionale sul documento Actor (Misskey/Firefish e simili).
     * Mastodon di solito lo espone solo sulla collection.
     *
     * @param  array<string, mixed>  $document
     */
    private function documentCount(array $document, string $key): ?int
    {
        $value = $document[$key] ?? null;

        if (is_int($value) && $value >= 0) {
            return $value;
        }

        if (is_string($value) && is_numeric($value) && (int) $value >= 0) {
            return (int) $value;
        }

        return null;
    }

    private function coerceBoolean(mixed $value, bool $default): bool
    {
        if (is_array($value)) {
            if (array_key_exists('@value', $value)) {
                return $this->coerceBoolean($value['@value'], $default);
            }

            if ($value !== [] && array_is_list($value)) {
                return $this->coerceBoolean($value[0], $default);
            }

            return $default;
        }

        if (is_bool($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (int) $value === 1;
        }

        if (is_string($value)) {
            $normalized = strtolower(trim($value));

            if (in_array($normalized, ['true', '1', 'yes'], true)) {
                return true;
            }

            if (in_array($normalized, ['false', '0', 'no'], true)) {
                return false;
            }
        }

        return $default;
    }

    private function extractImageUrl(mixed $image): ?string
    {
        if (is_string($image)) {
            return $image;
        }

        if (is_array($image) && isset($image['url']) && is_string($image['url'])) {
            return $image['url'];
        }

        return null;
    }
}

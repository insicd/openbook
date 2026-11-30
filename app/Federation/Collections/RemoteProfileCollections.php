<?php

namespace App\Federation\Collections;

use App\Application\Services\DomainBlockManager;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Fetch\FederationFetchSigner;
use App\Federation\Inbox\RemoteContentSanitizer;
use App\Federation\Support\ActivityPubUri;
use App\Infrastructure\Security\Http\SafeHttpClient;
use App\Infrastructure\Security\Http\SsrfViolationException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;

final class RemoteProfileCollections
{
    private const MAX_INDEX_PAGES = 10;

    private const MAX_INDEX_ITEMS = 50;

    public function __construct(
        private readonly SafeHttpClient $http,
        private readonly FederationFetchSigner $signer,
        private readonly DomainBlockManager $domainBlocks,
        private readonly RemoteActorResolver $actors,
        private readonly RemoteCollectionItemResolver $members,
    ) {}

    public function refreshIndex(Actor $actor): void
    {
        if ($actor->isLocal() || $actor->isFeed() || ! $actor->isActive() || $actor->isRemotelySuspended()
            || ! $this->claimRefresh($actor, 'featured_collections_fetched_at')) {
            return;
        }
        $claimedAt = $actor->featured_collections_fetched_at->toDateTimeString();
        $actor->loadMissing('endpoints');
        $previousUrl = $actor->endpoints?->featured_collections;
        $actor = $this->actors->resolveByUri($actor->uri, forceRefresh: $previousUrl === null) ?? $actor;
        $url = $this->url($actor->endpoints?->featured_collections, $actor->uri);
        // The actor resolver invalidates the refresh timestamp when the endpoint changes.
        if ($url === null || $actor->isRemotelySuspended() || ! $actor->isActive()
            || ($url !== $previousUrl && ! $this->claimRefresh($actor, 'featured_collections_fetched_at'))) {
            return;
        }
        if ($url !== $previousUrl) {
            $claimedAt = $actor->featured_collections_fetched_at->toDateTimeString();
        }

        $items = $this->indexItems($url);
        if ($items === null) {
            return;
        }

        $listed = [];
        foreach ($items as $item) {
            $uri = $this->url(is_array($item) ? ($item['id'] ?? null) : $item, $actor->uri);
            if ($uri === null || strlen($uri) > 255) {
                continue;
            }
            $document = is_string($item) ? $this->fetch($uri) : $item;
            if ($document === null) {
                return;
            }
            if ($this->isListedCollection($document, $actor, $uri)) {
                $listed[$uri] = $this->metadata($document);
            }
        }

        DB::transaction(function () use ($actor, $url, $listed, $claimedAt): void {
            $owner = Actor::query()->lockForUpdate()->find($actor->id);
            if ($owner === null || ! $owner->isActive() || $owner->isRemotelySuspended()
                || $owner->featured_collections_fetched_at?->toDateTimeString() !== $claimedAt
                || $owner->endpoints()->value('featured_collections') !== $url) {
                return;
            }

            $collections = Collection::query()->where('actor_id', $owner->id)->whereNotNull('remote_uri');
            foreach ($listed as $uri => $attributes) {
                $collection = Collection::query()->firstOrCreate(
                    ['remote_uri' => $uri],
                    $attributes + ['actor_id' => $owner->id, 'visibility' => 'public'],
                );
                if ($collection->actor_id === $owner->id && ! $collection->wasRecentlyCreated) {
                    $collection->update($attributes);
                }
            }
            $collections->whereNotIn('remote_uri', array_keys($listed))->delete();
        });
    }

    public function refreshDetail(Collection $collection): ?Collection
    {
        $this->refreshIndex($collection->actor);
        $current = $this->availableDetail($collection);
        if ($current === null) {
            return null;
        }

        $this->refreshMembers($current, $current->actor);

        return $this->availableDetail($current);
    }

    private function availableDetail(Collection $collection): ?Collection
    {
        $current = $collection->fresh('actor');

        return $current !== null && $current->actor_id === $collection->actor_id
            && $current->remote_uri !== null && $current->isAvailable() ? $current : null;
    }

    private function refreshMembers(Collection $collection, Actor $owner): void
    {
        $url = $collection->remote_uri;
        if ($this->url($url, $owner->uri) === null || ! $this->claimRefresh($collection, 'refreshed_at')) {
            return;
        }

        $document = $this->fetch($url);
        if ($document === null) {
            return;
        }
        if (($document['discoverable'] ?? null) === false && $this->isCollection($document, $owner, $url)) {
            Collection::query()->whereKey($collection->id)->where('refreshed_at', $collection->refreshed_at)->delete();

            return;
        }
        $entries = $document['orderedItems'] ?? null;
        if (! $this->isListedCollection($document, $owner, $url) || ! is_array($entries) || ! array_is_list($entries)) {
            return;
        }

        $uris = [];
        foreach ($entries as $position => $entry) {
            if (! is_array($entry) || ($entry['type'] ?? null) !== 'FeaturedItem') {
                continue;
            }
            $uri = $this->url($entry['featuredObject'] ?? null);
            if ($uri !== null) {
                // The remote curator's published list is the source for membership.
                $uris[$uri] ??= $position;
            }
        }

        $knownActors = [];
        $knownPosts = [];
        foreach (array_chunk(array_keys($uris), 500) as $batch) {
            $actors = Actor::query()->whereIn('uri', $batch)->pluck('id', 'uri')->all();
            $knownActors += $actors;
            $unresolved = array_diff($batch, array_keys($actors));
            if ($unresolved !== []) {
                $knownPosts += Post::query()->whereIn('uri', $unresolved)->pluck('id', 'uri')->all();
            }
        }
        $refreshedAt = $collection->refreshed_at->toDateTimeString();
        $actors = [];
        $posts = [];
        $deadline = now()->addSeconds(max(1, (int) config('openbook.federation.fetch.timeout_seconds', 10)));
        $deferred = false;
        $resolved = false;

        foreach ($uris as $uri => $position) {
            if (isset($knownActors[$uri])) {
                $actors[$knownActors[$uri]] ??= ['position' => $position];

                continue;
            }
            if (isset($knownPosts[$uri])) {
                $posts[$knownPosts[$uri]] ??= ['position' => $position];

                continue;
            }
            if (now()->gte($deadline)) {
                $deferred = true;

                continue;
            }
            try {
                $item = $this->members->resolve($uri);
            } catch (\Throwable $exception) {
                report($exception);

                continue;
            }

            if ($item instanceof Actor) {
                $actors[$item->id] ??= ['position' => $position];
                $resolved = true;
            } elseif ($item instanceof Post && $item->isPublished() && $item->visibility === Post::VISIBILITY_PUBLIC) {
                $posts[$item->id] ??= ['position' => $position];
                $resolved = true;
            }
        }

        DB::transaction(function () use ($collection, $document, $actors, $posts, $refreshedAt, $deferred, $resolved): void {
            // Network requests run before the lock. Keep any newer snapshot or invalidation.
            $current = Collection::query()->lockForUpdate()->find($collection->id);
            if ($current?->refreshed_at?->toDateTimeString() !== $refreshedAt) {
                return;
            }

            if ($deferred && $resolved) {
                // A later visit can continue a partial import using the entries already saved.
                $current->refreshed_at = now()->subDay()->addMinute();
            }
            $current->update($this->metadata($document));
            $current->actors()->sync($actors);
            $current->posts()->sync($posts);
        });
    }

    /** @return list<mixed>|null */
    private function indexItems(string $root): ?array
    {
        $url = $root;
        $visited = [];
        $items = [];
        $total = null;
        for ($page = 0; $page < self::MAX_INDEX_PAGES; $page++) {
            $visited[$url] = true;
            $document = $this->fetch($url);
            if (! in_array($document['type'] ?? null, ['Collection', 'OrderedCollection', 'CollectionPage', 'OrderedCollectionPage'], true)) {
                return null;
            }
            if (isset($document['partOf']) && $this->url($document['partOf'], $root) !== $root) {
                return null;
            }
            $count = $document['totalItems'] ?? null;
            if ($page === 0 && is_int($count) && $count >= 0) {
                $total = $count;
            }
            $entries = $document['items'] ?? $document['orderedItems'] ?? null;
            if (is_array($entries) && array_is_list($entries)) {
                if (count($items) + count($entries) > self::MAX_INDEX_ITEMS) {
                    return null;
                }
                array_push($items, ...$entries);
                $next = $document['next'] ?? null;
                // Mastodon can link the last page back to the unpaginated index.
                if ($next === null || $this->url($next, $root) === $root) {
                    return $total === null || count($items) >= $total ? $items : null;
                }
            } else {
                $next = $document['first'] ?? null;
                if ($page === 0 && $next === null && $total === 0) {
                    return [];
                }
            }

            $url = $this->url($next, $root);
            if ($url === null || isset($visited[$url])) {
                return null;
            }
        }

        return null;
    }

    private function isCollection(array $document, Actor $owner, string $uri): bool
    {
        return ($document['type'] ?? null) === 'FeaturedCollection'
            && ($document['id'] ?? null) === $uri
            && is_string($document['attributedTo'] ?? null)
            && ActivityPubUri::same($document['attributedTo'], $owner->uri);
    }

    private function isListedCollection(array $document, Actor $owner, string $uri): bool
    {
        return $this->isCollection($document, $owner, $uri)
            && ($document['discoverable'] ?? true) !== false
            && is_string($document['name'] ?? null) && trim($document['name']) !== '';
    }

    private function metadata(array $document): array
    {
        $translations = $document['summaryMap'] ?? null;
        $summary = $document['summary'] ?? (is_array($translations) ? reset($translations) : null);

        return [
            'name' => mb_substr(trim($document['name']), 0, 100),
            'description' => is_string($summary) ? mb_substr(RemoteContentSanitizer::toPlainText($summary), 0, 2000) : null,
        ];
    }

    private function claimRefresh(Model $model, string $column): bool
    {
        $now = now();
        $updated = $model->newQuery()->whereKey($model->getKey())
            ->where(fn ($query) => $query->whereNull($column)->orWhere($column, '<=', $now->copy()->subDay()))
            ->toBase()->update([$column => $now]);
        if ($updated === 1) {
            $model->setAttribute($column, $now);
        }

        return $updated === 1;
    }

    private function url(mixed $value, ?string $sameHostAs = null): ?string
    {
        $url = is_array($value) ? ($value['id'] ?? $value['@id'] ?? null) : $value;
        if (! is_string($url) || ! in_array(parse_url($url, PHP_URL_SCHEME), ['https', 'http'], true)) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        if (! is_string($host) || ($sameHostAs !== null && strcasecmp($host, (string) parse_url($sameHostAs, PHP_URL_HOST)) !== 0)
            || $this->domainBlocks->isBlockedHost($host)) {
            return null;
        }

        return $url;
    }

    private function fetch(string $url): ?array
    {
        try {
            $response = $this->http->get($url, ['Accept' => 'application/activity+json'], $this->signer->resolve());
        } catch (ConnectionException|SsrfViolationException) {
            return null;
        }

        return $response->successful() ? $response->json() : null;
    }
}

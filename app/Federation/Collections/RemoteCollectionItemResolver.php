<?php

namespace App\Federation\Collections;

use App\Application\Services\DomainBlockManager;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Inbox\RemoteNoteDocumentFetcher;
use App\Federation\Inbox\RemoteNoteUpserter;
use App\Federation\Inbox\RemotePostObject;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Support\ActivityPubTimestamp;
use App\Federation\Support\ActivityPubUri;

final class RemoteCollectionItemResolver
{
    public function __construct(
        private readonly ObjectResolver $objects,
        private readonly RemoteNoteDocumentFetcher $documents,
        private readonly RemoteActorResolver $actors,
        private readonly RemoteNoteUpserter $posts,
        private readonly DomainBlockManager $blocks,
    ) {}

    public function resolve(string $uri): Actor|Post|null
    {
        if ($this->blocks->isBlockedUrl($uri)) {
            return null;
        }
        $existing = $this->objects->resolveLocalReference($uri)['subject'] ?? $this->objects->resolvePost($uri);
        if ($existing instanceof Actor || $existing instanceof Post) {
            return $existing;
        }

        $document = $this->documents->fetchDocument($uri);
        $note = $document === null ? null : RemotePostObject::unwrap($document);
        if ($note === null) {
            return $this->actors->resolveFetchedDocument($document, $uri);
        }

        $id = $note['id'] ?? null;
        $author = RemotePostObject::primaryAuthorUri($note['attributedTo'] ?? null);
        if (! is_string($id) || ! ActivityPubUri::same($id, $uri)
            || $author === null || $this->blocks->isBlockedUrl($author)
            || strcasecmp((string) parse_url($id, PHP_URL_HOST), (string) parse_url($author, PHP_URL_HOST)) !== 0
            || RemotePostObject::inReplyToTarget($note) !== null
            || $this->posts->visibilityFromAudience($note) !== Post::VISIBILITY_PUBLIC) {
            return null;
        }

        $actor = $this->objects->resolveActor($author);
        if ($actor === null || $actor->isLocal() || ! $actor->isActive() || $actor->isRemotelySuspended()
            || ! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $actor->uri)) {
            return null;
        }

        $publishedAt = is_string($note['published'] ?? null) ? $note['published'] : null;

        return $this->posts->upsertPost($note, $id, $actor, RemotePostObject::body($note),
            ActivityPubTimestamp::parse($publishedAt), notifyMentions: false, resolveQuote: false, trackDelivery: false);
    }
}

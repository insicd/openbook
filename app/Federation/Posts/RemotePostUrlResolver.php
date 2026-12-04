<?php

namespace App\Federation\Posts;

use App\Application\Services\DomainBlockManager;
use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Inbox\InboxReplyForwarder;
use App\Federation\Inbox\RemoteNoteDocumentFetcher;
use App\Federation\Inbox\RemoteNoteUpserter;
use App\Federation\Inbox\RemotePostObject;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Support\ActivityPubTimestamp;
use App\Federation\Support\ActivityPubUri;
use Illuminate\Support\Facades\DB;

final class RemotePostUrlResolver
{
    private const MAX_THREAD_OBJECTS = 5;

    public function __construct(
        private readonly ObjectResolver $objects,
        private readonly RemoteNoteDocumentFetcher $documents,
        private readonly RemoteNoteUpserter $posts,
        private readonly DomainBlockManager $blocks,
    ) {}

    public function resolveCached(string $uri, ?Actor $viewer): Post|Comment|null
    {
        $cached = $this->objects->resolvePostOrComment($uri);

        return $cached !== null && $this->isVisible($cached, $viewer) ? $cached : null;
    }

    /** @param array<string, mixed>|null $document */
    public function resolveFetchedDocument(?array $document, string $requestedUri, ?Actor $viewer): Post|Comment|null
    {
        $note = $document === null ? null : RemotePostObject::unwrap($document);

        return $note === null ? null : $this->importNote($note, $requestedUri, $viewer, []);
    }

    /**
     * @param  array<string, mixed>  $note
     * @param  list<string>  $visited
     */
    private function importNote(array $note, string $requestedUri, ?Actor $viewer, array $visited): Post|Comment|null
    {
        $id = $note['id'] ?? null;
        if (! is_string($id) || $id === '' || $this->blocks->isBlockedUrl($requestedUri) || $this->blocks->isBlockedUrl($id)
            || count($visited) >= self::MAX_THREAD_OBJECTS || in_array(ActivityPubUri::normalize($id), $visited, true)) {
            return null;
        }

        // A copy on another server is only a pointer to the authoritative object.
        if (! ActivityPubUri::sameOrigin($requestedUri, $id)) {
            $note = $this->documents->fetch($id, $viewer);
            if ($note === null || ! is_string($note['id'] ?? null) || ! ActivityPubUri::same($note['id'], $id)) {
                return null;
            }
        }

        $existing = $this->objects->resolvePostOrComment($id);
        if ($existing !== null) {
            return $this->isVisible($existing, $viewer) ? $existing : null;
        }

        $authorUri = RemotePostObject::primaryAuthorUri($note['attributedTo'] ?? null);
        if ($authorUri === null || ! ActivityPubUri::sameOrigin($id, $authorUri)
            || $this->blocks->isBlockedUrl($authorUri)
            || ! InboxReplyForwarder::isPublicVisibility($this->posts->visibilityFromAudience($note))
            || RemotePostObject::isPollVote($note)) {
            return null;
        }
        $author = $this->objects->resolveActor($authorUri);
        if ($author === null || $author->isLocal() || ! $author->isActive() || $author->isRemotelySuspended()
            || ! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $author->uri)) {
            return null;
        }
        try {
            $published = is_string($note['published'] ?? null) ? $note['published'] : null;
            $publishedAt = ActivityPubTimestamp::parse($published);
        } catch (\InvalidArgumentException) {
            return null;
        }

        $parentUri = RemotePostObject::inReplyToTarget($note);
        if ($parentUri !== null) {
            if (! RemotePostObject::hasType($note['type'] ?? null, 'Note')) {
                return null;
            }
            $visited[] = ActivityPubUri::normalize($id);
            $parent = $this->resolveCached($parentUri, $viewer);
            if ($parent === null) {
                if (count($visited) >= self::MAX_THREAD_OBJECTS) {
                    return null;
                }
                $parentDocument = $this->documents->fetch($parentUri, $viewer);
                $parent = $parentDocument === null ? null : $this->importNote($parentDocument, $parentUri, $viewer, $visited);
            }
            if ($parent === null || ! InboxReplyForwarder::isPublicThread($parent)) {
                return null;
            }
            $content = DB::transaction(fn (): ?Comment => $this->posts->upsertComment($note, $id, $author, RemotePostObject::body($note),
                $parent instanceof Post ? $parent : null, $parent instanceof Comment ? $parent : null, notifyMentions: false));
        } else {
            $content = $this->posts->upsertPost($note, $id, $author, RemotePostObject::body($note),
                $publishedAt, notifyMentions: false, resolveQuote: false, trackDelivery: false);
        }

        return $content !== null && $this->isVisible($content, $viewer) ? $content : null;
    }

    private function isVisible(Post|Comment $content, ?Actor $viewer): bool
    {
        $post = $content instanceof Post ? $content : $content->post;

        return $content->isPublished() && $post !== null && $post->isPublished()
            && $post->actor?->isActive() && ! $post->actor->isRemotelySuspended()
            && ! $this->blocks->isBlockedUrl($content->uri ?? '')
            && $content->actor?->isActive() && ! $content->actor->isRemotelySuspended()
            && ! $this->blocks->isBlockedUrl($content->actor->uri)
            && ! $this->blocks->isBlockedUrl($post->uri ?? '')
            && Post::query()->whereKey($post->id)->visibleTo($viewer)->exists();
    }
}

<?php

namespace App\Federation\Inbox;

use App\Application\Services\DomainBlockManager;
use App\Domain\Events\Event;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Events\RemoteEventUrlResolver;
use App\Federation\Posts\RemotePostUrlResolver;
use App\Federation\Resolution\ObjectResolver;
use App\Federation\Serialization\NoteSerializer;
use App\Federation\Support\ActivityPubUri;
use App\Federation\Support\ObjectLink;

final class DirectMessageShareResolver
{
    public function __construct(
        private readonly ObjectResolver $objects,
        private readonly RemoteNoteDocumentFetcher $documents,
        private readonly RemoteActorResolver $actors,
        private readonly RemoteEventUrlResolver $events,
        private readonly RemotePostUrlResolver $posts,
        private readonly DomainBlockManager $blocks,
    ) {}

    /** @param list<ObjectLink> $links */
    public function sync(Post $message, Actor $sender, array $links, ?string $quoteUri): void
    {
        if (! $message->isDirectMessage()) {
            return;
        }

        $quoteOnly = $links === [] && $quoteUri !== null;
        if ($quoteOnly) {
            $links[] = new ObjectLink($quoteUri, $quoteUri);
        }
        if ($links === [] && $message->wasRecentlyCreated) {
            return;
        }

        $link = count($links) === 1 ? $links[0] : null;
        $target = $link === null ? null : $this->targetForMessage($message, $sender, $link, $quoteUri);
        $attributes = [
            'quoted_post_id' => $target instanceof Post ? $target->id : null,
            'quoted_actor_id' => $target instanceof Actor ? $target->id : null,
            'quoted_event_id' => $target instanceof Event ? $target->id : null,
            'quoted_hashtag_id' => $target instanceof Hashtag ? $target->id : null,
        ];
        if ($target !== null) {
            $attributes['body'] = $quoteOnly
                ? RemotePostObject::stripQuoteFallbackFromBody($message->body, $quoteUri)
                : $link->withoutFallback($message->body);
        }

        $message->fill($attributes);
        if ($message->isDirty()) {
            $message->save();
        }
    }

    private function targetForMessage(Post $message, Actor $sender, ObjectLink $link, ?string $quoteUri): Actor|Event|Post|Hashtag|null
    {
        $uri = $link->uri;
        if ($uri === $message->uri || ($quoteUri !== null && ($quoteUri !== $uri || $link->hashtag !== null))) {
            return null;
        }

        $recipient = $message->conversation?->localRecipientFor($sender);
        if (! $recipient?->isActive() || $this->blocks->isBlockedUrl($uri)) {
            return null;
        }

        if ($link->hashtag !== null) {
            return Hashtag::forMessageShare($link->hashtag, create: true);
        }

        $target = $this->resolve($uri, $recipient);

        return $quoteUri === null || $target instanceof Post ? $target : null;
    }

    private function resolve(string $uri, Actor $recipient): Actor|Event|Post|null
    {
        $target = Actor::query()->where('uri', $uri)->first()
            ?? $this->objects->resolveEvent($uri)
            ?? $this->objects->resolvePost($uri)
            ?? $this->fetch($uri, $recipient);

        if ($target === null) {
            return null;
        }

        if ($target instanceof Actor) {
            return $target->activityPubId() === $uri && $target->hasShareableProfile() ? $target : null;
        }

        $author = $target->actor;
        if (! $author?->isActive() || $author->isRemotelySuspended() || $this->blocks->isBlockedUrl($author->uri)) {
            return null;
        }

        if ($target instanceof Event) {
            return $target->uri === $uri && ! $target->isDeleted()
                && Event::query()->whereKey($target->id)->visibleTo($recipient)->exists() ? $target : null;
        }

        return NoteSerializer::postUri($target) === $uri
            && Post::query()->whereKey($target->id)->availableTo($recipient)->exists() ? $target : null;
    }

    private function fetch(string $uri, Actor $recipient): Actor|Event|Post|null
    {
        if (ActivityPubUri::sameOrigin($uri, url('/'))) {
            return null;
        }

        try {
            return $this->import($uri, $recipient);
        } catch (\InvalidArgumentException|\ValueError|\TypeError|\ErrorException) {
            // A malformed optional preview must not prevent delivery of the message.
            return null;
        }
    }

    private function import(string $uri, Actor $recipient): Actor|Event|Post|null
    {
        // The sender supplies a pointer only. Import the original object from its own origin.
        $document = $this->documents->fetchDocument($uri, followRedirects: false);
        if (($document['id'] ?? null) !== $uri) {
            return null;
        }
        $type = $document['type'] ?? null;
        if (in_array($type, RemoteActorResolver::ACTOR_TYPES, true)) {
            return $this->actors->resolveFetchedDocument($document, $uri);
        }
        if (RemoteEventObject::isEvent($type)) {
            $creator = RemoteEventObject::primaryAuthorUri($document);

            return $creator !== null && ActivityPubUri::sameOrigin($uri, $creator)
                ? $this->events->resolveFetchedDocument($document) : null;
        }
        if (! RemotePostObject::isPostable($type) || RemotePostObject::inReplyToTarget($document) !== null
            || RemotePostObject::isExplicitDirectMessage($document)) {
            return null;
        }
        $post = $this->posts->resolveFetchedDocument($document, $uri, $recipient);

        return $post instanceof Post ? $post : null;
    }
}

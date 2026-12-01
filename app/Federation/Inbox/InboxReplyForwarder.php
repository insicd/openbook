<?php

namespace App\Federation\Inbox;

use App\Domain\Comments\Comment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Support\ActivityPubUri;
use App\Infrastructure\Security\LinkedData\LinkedDataSignature;

/** Forward verified public replies to local thread authors' followers. */
final class InboxReplyForwarder
{
    public function __construct(
        private readonly ActivityDelivery $delivery,
        private readonly LinkedDataSignature $signatures,
    ) {}

    /**
     * @param  array<string, mixed>  $activity
     */
    public function forward(array $activity, Actor $author, Post|Comment $parent, Comment $reply): void
    {
        $type = $activity['type'] ?? null;
        $actorUri = $activity['actor'] ?? null;
        $actorUri = is_array($actorUri) ? ($actorUri['id'] ?? null) : $actorUri;
        $object = $activity['object'] ?? null;
        if (! isset($activity['signature']) || ! $reply->isPublished()
            || ! in_array($type, ['Create', 'Update', 'Delete'], true)
            || ($type === 'Create' && ! $reply->wasRecentlyCreated)
            || ($type !== 'Delete' && (! $author->isActive() || $author->isRemotelySuspended()))
            || ! is_string($actorUri) || ! ActivityPubUri::same($actorUri, $author->uri)
            || ! ActivityPubUri::sameOrigin($reply->uri ?? '', $author->uri)
            || ! empty($activity['bto']) || ! empty($activity['bcc'])
            || (is_array($object) && (! empty($object['bto']) || ! empty($object['bcc'])))) {
            return;
        }

        if (! self::isPublicThread($parent)
            || $this->signatures->verifyActor($activity, $author->uri) === null) {
            return;
        }

        $post = $reply->post;
        $localAuthors = collect([$post->actor, $parent->actor])
            ->filter(fn (Actor $actor): bool => $actor->isLocal() && $actor->isActive())->unique('id')->values();
        $signer = $localAuthors->first();
        if ($signer !== null) {
            $this->delivery->forwardToFollowers($signer, $activity, $author, $localAuthors->slice(1));
        }
    }

    public static function isPublicVisibility(string $visibility): bool
    {
        return in_array($visibility, [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED], true);
    }

    public static function isPublicThread(Post|Comment $parent): bool
    {
        $post = $parent instanceof Post ? $parent : $parent->post;

        return $parent->isPublished() && $post?->isPublished()
            && self::isPublicVisibility($post->visibility)
            && $post->conversation_id === null && ! $post->isInPrivateCommunity();
    }
}

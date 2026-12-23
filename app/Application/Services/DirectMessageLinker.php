<?php

namespace App\Application\Services;

use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;

/**
 * Collega un post direct federato alla conversazione 1:1 e notifica il destinatario locale.
 */
final class DirectMessageLinker
{
    public function __construct(
        private readonly ConversationResolver $conversations,
        private readonly NotificationCreator $notificationCreator,
    ) {}

    public function link(Post $post, Actor $author, Actor $recipient, bool $notify): void
    {
        if ($post->visibility !== Post::VISIBILITY_DIRECT || $post->conversation_id !== null || $author->id === $recipient->id) {
            return;
        }

        $conversation = $this->conversations->findOrCreate($author, $recipient);
        $post->update(['conversation_id' => $conversation->id]);
        $this->conversations->touch($conversation, $post->created_at);

        $post->setRelation('conversation', $conversation);
        if ($notify) {
            $this->notifyRecipient($post, $author);
        }
    }

    public function notifyRecipient(Post $post, Actor $author): void
    {
        if (! $post->isDirectMessage()) {
            return;
        }

        $other = $post->conversation?->localRecipientFor($author);
        if ($other !== null) {
            $this->notificationCreator->notifyMessage($other, $author, $post);
        }
    }
}

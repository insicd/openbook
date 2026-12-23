<?php

namespace App\Application\Services;

use App\Domain\Messaging\Conversation;
use App\Domain\Posts\Mention;
use App\Domain\Posts\Post;
use App\Exceptions\MessageSendingDenied;
use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Serialization\ActivitySerializer;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Invia un messaggio privato 1:1 in una conversazione esistente o nuova.
 */
final class MessageComposer
{
    public const MAX_LENGTH = 5000;

    public function __construct(
        private readonly ConversationResolver $conversations,
        private readonly DirectMessagePolicy $policy,
        private readonly MessageShareResolver $shares,
        private readonly NotificationCreator $notificationCreator,
        private readonly ActivityDelivery $delivery,
    ) {}

    /** @param array<string, string|null> $shareIds */
    public function send(
        Actor $sender,
        Actor $recipient,
        string $body,
        ?Conversation $conversation = null,
        array $shareIds = [],
    ): Post {
        ContentCreationGuard::ensureAllowed($sender);

        RemoteInteractionGuard::assertAllowed($sender, $recipient);

        if (! $this->policy->canSend($sender, $recipient)) {
            throw MessageSendingDenied::withMessages([
                'body' => [__('openbook.messages.errors.cannot_message')],
            ]);
        }

        if ($conversation !== null) {
            abort_unless($conversation->involves($sender) && $conversation->involves($recipient), 403);
        }

        $share = $this->shares->resolve($sender, $recipient, $shareIds);
        $body = Str::trim($body);
        if ($body === '' && $share === []) {
            throw ValidationException::withMessages([
                'body' => [__('openbook.messages.errors.empty_body')],
            ]);
        }

        $conversation ??= $this->conversations->findOrCreate($sender, $recipient);

        $post = DB::transaction(function () use ($sender, $recipient, $body, $conversation, $share) {
            $post = Post::query()->create([
                'actor_id' => $sender->id,
                'body' => $body,
                'visibility' => Post::VISIBILITY_DIRECT,
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => now(),
                'conversation_id' => $conversation->id,
                ...$share,
            ]);

            Mention::query()->firstOrCreate([
                'mentionable_type' => $post->getMorphClass(),
                'mentionable_id' => $post->id,
                'actor_id' => $recipient->id,
            ]);

            $this->conversations->touch($conversation, $post->created_at);

            $this->notificationCreator->notifyMessage($recipient, $sender, $post);

            return $post;
        });

        if ($sender->isLocal()) {
            $this->delivery->deliverContent($post, ActivitySerializer::create($post));
        }

        return $post;
    }
}

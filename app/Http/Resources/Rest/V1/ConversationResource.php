<?php

namespace App\Http\Resources\Rest\V1;

use App\Domain\Messaging\Conversation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ConversationResource extends JsonResource
{
    public static $wrap = null;

    public function __construct(
        Conversation $conversation,
        private readonly ?MessageResource $lastMessage,
        private readonly ?string $lastReadMessageId,
        private readonly bool $unread,
        private readonly bool $canSend,
    ) {
        parent::__construct($conversation);
    }

    public function toArray(Request $request): array
    {
        $conversation = $this->resource;

        return [
            'conversationId' => $conversation->id,
            'conversationType' => 'individual',
            'conversationParticipants' => PersonReferenceResource::collection([
                $conversation->participantLow, $conversation->participantHigh,
            ])->resolve($request),
            'conversationUnread' => $this->unread,
            'conversationLastReadMessageId' => $this->lastReadMessageId,
            'conversationCanSend' => $this->canSend,
            'conversationLastMessage' => $this->lastMessage?->resolve($request),
        ];
    }
}

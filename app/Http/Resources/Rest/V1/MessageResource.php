<?php

namespace App\Http\Resources\Rest\V1;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class MessageResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        $message = $this->resource;
        $data = [
            'messageId' => $message->id,
            'messageConversationId' => $message->conversation_id,
            'messageAuthor' => (new PersonReferenceResource($message->actor))->resolve($request),
            'messageContent' => $message->body,
            'messagePublishedAt' => $message->published_at->toISOString(),
            'messageReceivedAt' => $message->created_at->toISOString(),
        ];
        $share = ShareResource::fromMessage($message);
        if ($share !== null) {
            $data['messageShare'] = $share;
        }

        return $data;
    }
}

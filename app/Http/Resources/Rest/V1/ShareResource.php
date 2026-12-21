<?php

namespace App\Http\Resources\Rest\V1;

use App\Domain\Posts\Post;

final class ShareResource
{
    /** @return array<string, string>|null */
    public static function fromMessage(Post $message): ?array
    {
        // Only use relations loaded with the viewer's access checks. Never lazy-load a share.
        $visible = $message->getRelations();

        return match (true) {
            isset($visible['quotedPost']) => ['shareType' => 'post', 'postId' => $visible['quotedPost']->id],
            isset($visible['quotedActor']) => ['shareType' => 'person', 'personId' => $visible['quotedActor']->id],
            isset($visible['quotedEvent']) => ['shareType' => 'event', 'eventId' => $visible['quotedEvent']->id],
            isset($visible['quotedHashtag']) => ['shareType' => 'hashtag', 'hashtagName' => $visible['quotedHashtag']->name],
            default => null,
        };
    }
}

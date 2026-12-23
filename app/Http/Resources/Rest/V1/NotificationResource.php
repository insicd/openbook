<?php

namespace App\Http\Resources\Rest\V1;

use App\Domain\Comments\Comment;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Post;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Str;

final class NotificationResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        /** @var Notification $notification */
        $notification = $this->resource;
        $data = [
            'notificationId' => $notification->id,
            'notificationType' => Str::camel($notification->type),
            'notificationCreatedAt' => $notification->created_at?->toISOString(),
            'notificationRead' => $notification->isRead(),
            'notificationMessage' => $notification->message($request->user()->settings?->locale),
        ];
        if ($notification->actor !== null) {
            $data['notificationActor'] = (new PersonReferenceResource($notification->actor))->resolve($request);
        }

        $target = $notification->notifiable;
        if ($notification->isMessage()) {
            if (! $target instanceof Post || ! $target->isDirectMessage()) {
                return $data;
            }

            $data['notificationTarget'] = ['conversationId' => $target->conversation_id, 'messageId' => $target->id];
            $share = $notification->type === Notification::TYPE_CONTENT_SHARED ? ShareResource::fromMessage($target) : null;
            if ($share !== null) {
                $data['notificationShare'] = $share;
            }

            return $data;
        }

        $person = $notification->targetActor();
        $destination = match (true) {
            $target instanceof Post => ['postId' => $target->id],
            $target instanceof Comment => ['postId' => $target->post_id, 'commentId' => $target->id],
            $person !== null => ['personId' => $person->id],
            default => null,
        };
        if ($destination !== null) {
            $data['notificationTarget'] = $destination;
        }

        return $data;
    }
}

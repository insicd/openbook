<?php

namespace App\Application\Services;

use App\Domain\Events\EventComment;
use App\Infrastructure\Media\MediaStorage;
use Illuminate\Support\Facades\DB;

final class EventCommentSoftDeleter
{
    public function delete(EventComment $comment): bool
    {
        if (! $comment->isPublished()) {
            return false;
        }

        $media = $comment->media()->with('variants')->get();

        DB::transaction(function () use ($comment): void {
            $comment->attachments()->delete();
            $comment->mentions()->delete();
            $comment->likes()->delete();
            $comment->forceFill([
                'body' => '',
                'custom_emojis' => null,
                'status' => EventComment::STATUS_DELETED,
                'likes_count' => 0,
                'edited_at' => now(),
            ])->save();
        });

        foreach ($media as $item) {
            app(MediaStorage::class)->deleteIfOrphaned($item);
        }

        return true;
    }
}

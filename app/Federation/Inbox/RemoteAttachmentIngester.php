<?php

namespace App\Federation\Inbox;

use App\Domain\Comments\Comment;
use App\Domain\Comments\CommentAttachment;
use App\Domain\Events\Event;
use App\Domain\Events\EventAttachment;
use App\Domain\Events\EventComment;
use App\Domain\Events\EventCommentAttachment;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostAttachment;
use App\Federation\Actors\Actor;
use App\Infrastructure\Media\AttachmentImageFormats;
use App\Infrastructure\Media\Media;
use Illuminate\Support\Facades\DB;

/**
 * Collega a un post o commento remoto le immagini dichiarate in "attachment"
 * (e anteprime icon/image) senza scaricarle: salva solo l'URL https in
 * {@see Media::$remote_url}, riusabile dalla stessa galleria dei contenuti locali.
 */
final class RemoteAttachmentIngester
{
    private const MAX_REMOTE_ATTACHMENTS = 20;

    /**
     * @param  array<string, mixed>  $document
     */
    public function sync(Post|Comment|Event|EventComment $content, Actor $author, array $document): void
    {
        if ($author->isLocal()) {
            return;
        }

        $descriptors = array_slice(
            $content instanceof Event
                ? RemotePostObject::imageAttachments($document)
                : RemotePostObject::mediaAttachments($document, $content instanceof Post && $content->remote_video !== null),
            0,
            self::MAX_REMOTE_ATTACHMENTS,
        );

        DB::transaction(function () use ($content, $author, $descriptors): void {
            $existingRemote = $content->media()
                ->whereNotNull('media.remote_url')
                ->get();

            if ($existingRemote->isNotEmpty()) {
                $content->media()->detach($existingRemote->pluck('id'));
                Media::query()
                    ->whereIn('id', $existingRemote->pluck('id'))
                    ->whereNotNull('remote_url')
                    ->whereDoesntHave('posts')
                    ->whereDoesntHave('comments')
                    ->whereDoesntHave('events')
                    ->whereDoesntHave('eventComments')
                    ->delete();
            }

            foreach ($descriptors as $position => $descriptor) {
                $media = Media::query()->firstOrCreate(
                    [
                        'actor_id' => $author->id,
                        'remote_url' => $descriptor['url'],
                    ],
                    [
                        'disk' => 'remote',
                        'path' => 'remote/'.sha1($descriptor['url']),
                        'mime_type' => $descriptor['mime']
                            ?? self::guessRemoteMime($descriptor['url']),
                        'byte_size' => 0,
                        'alt_text' => $descriptor['alt'],
                    ],
                );

                if ($media->alt_text !== $descriptor['alt'] || $media->mime_type !== ($descriptor['mime'] ?? $media->mime_type)) {
                    $media->forceFill([
                        'alt_text' => $descriptor['alt'] ?? $media->alt_text,
                        'mime_type' => $descriptor['mime'] ?? $media->mime_type,
                    ])->save();
                }

                if ($content instanceof Post) {
                    PostAttachment::query()->updateOrCreate(
                        [
                            'post_id' => $content->id,
                            'media_id' => $media->id,
                        ],
                        [
                            'position' => $position,
                            'exif' => $descriptor['exif'] ?? null,
                        ],
                    );
                } elseif ($content instanceof Comment) {
                    CommentAttachment::query()->updateOrCreate(
                        [
                            'comment_id' => $content->id,
                            'media_id' => $media->id,
                        ],
                        [
                            'position' => $position,
                        ],
                    );
                } elseif ($content instanceof Event) {
                    EventAttachment::query()->updateOrCreate(
                        [
                            'event_id' => $content->id,
                            'media_id' => $media->id,
                        ],
                        [
                            'position' => $position,
                        ],
                    );
                } else {
                    EventCommentAttachment::query()->updateOrCreate(
                        [
                            'event_comment_id' => $content->id,
                            'media_id' => $media->id,
                        ],
                        [
                            'position' => $position,
                        ],
                    );
                }
            }
        });
    }

    private static function guessRemoteMime(string $url): string
    {
        $path = (string) parse_url($url, PHP_URL_PATH);

        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'webm' => 'video/webm',
            'mp4', 'm4v', 'mov' => 'video/mp4',
            'mp3' => 'audio/mpeg',
            'ogg' => 'audio/ogg',
            'wav' => 'audio/wav',
            'm4a' => 'audio/mp4',
            'flac' => 'audio/flac',
            'aac' => 'audio/aac',
            default => AttachmentImageFormats::mimeForPath($path) ?? 'image/jpeg',
        };
    }
}

<?php

namespace App\Application\Services;

use App\Domain\Comments\Comment;
use App\Domain\Comments\CommentAttachment;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\ContentParser;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Infrastructure\Media\MediaUploader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Crea un commento (di primo livello o risposta annidata) e mantiene
 * coerenti i contatori denormalizzati di post e commento padre. Il limite di
 * profondita' configurato (OPENBOOK_COMMENT_MAX_DEPTH) e' un limite di
 * visualizzazione, non di scrittura: la struttura ad albero reale viene
 * sempre preservata, come richiesto dal design. Se l'autore e' locale, il
 * commento viene consegnato attraverso ActivityDelivery::deliverComment,
 * che condivide l'audience tra rappresentazione ActivityPub e inbox remote.
 */
final class CommentComposer
{
    public function __construct(
        private readonly ContentParser $contentParser,
        private readonly NotificationCreator $notificationCreator,
        private readonly ActivityDelivery $delivery,
        private readonly MediaUploader $mediaUploader,
    ) {}

    /**
     * @param  array<int, UploadedFile>  $images
     * @param  array<int, string|null>  $altTexts
     */
    public function compose(
        Actor $author,
        Post $post,
        string $body,
        ?Comment $parent = null,
        array $images = [],
        array $altTexts = [],
    ): Comment {
        ContentCreationGuard::ensureAllowed($author);

        RemoteInteractionGuard::assertAllowed($author, $post->actor, $parent?->actor);

        if ($parent !== null && $parent->post_id !== $post->id) {
            throw new InvalidArgumentException('Il commento padre non appartiene a questo post.');
        }

        $maxAttachments = (int) config('openbook.media.max_attachments_per_post');

        if (count($images) > $maxAttachments) {
            throw new InvalidArgumentException("Puoi allegare al massimo {$maxAttachments} file per commento.");
        }

        $comment = DB::transaction(function () use ($author, $post, $body, $parent, $images, $altTexts) {
            $comment = Comment::query()->create([
                'post_id' => $post->id,
                'parent_comment_id' => $parent?->id,
                'actor_id' => $author->id,
                'body' => $body,
                'status' => Comment::STATUS_PUBLISHED,
            ]);

            $post->increment('comments_count');

            if ($parent !== null) {
                $parent->increment('replies_count');
            }

            foreach (array_values($images) as $position => $image) {
                $media = $this->mediaUploader->store($image, $author, $altTexts[$position] ?? null);

                CommentAttachment::query()->create([
                    'comment_id' => $comment->id,
                    'media_id' => $media->id,
                    'position' => $position,
                ]);
            }

            $this->notifyThread($comment, $post, $author, $parent);
            $this->syncMentions($comment, $author);

            return $comment;
        });

        if ($author->isLocal()) {
            $this->delivery->deliverComment($comment, 'Create');
        }

        return $comment;
    }

    private function syncMentions(Comment $comment, Actor $author): void
    {
        $mentionedActors = $this->contentParser->extractMentionedActors($comment->body)
            ->filter(fn (Actor $actor): bool => $actor->id !== $author->id && ! ActorBlocks::between($author, $actor))->unique('id');
        $comment->mentions()->whereNotIn('actor_id', $mentionedActors->pluck('id'))->delete();
        foreach ($mentionedActors as $actor) {
            $mention = $comment->mentions()->firstOrCreate(['actor_id' => $actor->id]);
            if ($mention->wasRecentlyCreated && $actor->isLocal() && $actor->isPerson()) {
                $this->notificationCreator->notify($actor, Notification::TYPE_MENTION, $author, $comment);
            }
        }
        $comment->unsetRelation('mentions');
    }

    public function update(Actor $author, Comment $comment, string $body): Comment
    {
        return DB::transaction(function () use ($author, $comment, $body): Comment {
            $comment = Comment::query()->lockForUpdate()->findOrFail($comment->id);
            if ($comment->actor_id !== $author->id || ! $author->isLocal()
                || $comment->isRemote() || ! $comment->isPublished()) {
                throw new InvalidArgumentException('Questo commento non puo\' essere modificato.');
            }

            if ($comment->body === $body) {
                return $comment;
            }

            $previousRecipients = $comment->mentions()->with('actor')->get()->pluck('actor')->filter();
            $comment->forceFill(['body' => $body, 'edited_at' => now()])->save();
            $this->syncMentions($comment, $author);

            $comment->load('actor', 'mentions.actor', 'post.community.actor', 'post.actor', 'parent.actor', 'media');
            $this->delivery->deliverComment($comment, 'Update', $previousRecipients);

            return $comment;
        });
    }

    private function notifyThread(Comment $comment, Post $post, Actor $author, ?Comment $parent): void
    {
        if ($parent !== null) {
            $this->notificationCreator->notify($parent->actor, Notification::TYPE_REPLY, $author, $comment);

            return;
        }

        $this->notificationCreator->notify($post->actor, Notification::TYPE_COMMENT, $author, $comment);
    }
}

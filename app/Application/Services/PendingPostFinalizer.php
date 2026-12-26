<?php

namespace App\Application\Services;

use App\Domain\Posts\PendingPostPublication;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Infrastructure\Media\MediaStorage;
use App\Infrastructure\Media\VideoPreparer;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** Pubblica una sola volta un post dopo la preparazione dei media in staging. */
final class PendingPostFinalizer
{
    public function __construct(
        private readonly VideoPreparer $videoPreparer,
        private readonly PostComposer $postComposer,
    ) {}

    public function finalize(PendingPostPublication $publication, ?string $claimToken = null): Post
    {
        $publication = PendingPostPublication::query()
            ->with(['actor', 'attachments'])
            ->findOrFail($publication->id);

        if ($publication->post_id !== null) {
            return Post::query()->findOrFail($publication->post_id);
        }

        if ($claimToken !== null && $publication->claim_token !== $claimToken) {
            throw new \RuntimeException('Il claim del post in attesa non e\' piu\' valido.');
        }

        $this->assertAuthorCanPublish($publication->actor);
        $preparedMedia = [];
        try {
            foreach ($publication->attachments as $attachment) {
                $preparedMedia[] = $this->videoPreparer->prepare($attachment);
            }
            $post = DB::transaction(function () use ($publication, $preparedMedia, $claimToken): Post {
                $locked = PendingPostPublication::query()
                    ->with('actor')
                    ->lockForUpdate()
                    ->findOrFail($publication->id);

                if ($locked->post_id !== null) {
                    return Post::query()->findOrFail($locked->post_id);
                }

                if ($claimToken !== null && $locked->claim_token !== $claimToken) {
                    throw new \RuntimeException('Il claim del post in attesa non e\' piu\' valido.');
                }

                $this->assertAuthorCanPublish($locked->actor);
                $payload = $locked->payload;
                $payload['prepared_media'] = $preparedMedia;
                $post = $this->postComposer->compose($locked->actor, $payload);

                $locked->forceFill([
                    'status' => PendingPostPublication::STATUS_PUBLISHED,
                    'post_id' => $post->id,
                    'payload' => Arr::except($locked->payload, ['generator', 'prepared_exif']),
                    'claimed_at' => null,
                    'claim_token' => null,
                    'last_error' => null,
                ])->save();

                return $post;
            });
        } catch (\Throwable $exception) {
            foreach ($preparedMedia as $index => $prepared) {
                $paths = array_values(array_filter([
                    $prepared->path !== $publication->attachments[$index]->path ? $prepared->path : null,
                    $prepared->thumbnailPath,
                ]));
                if ($paths !== []) {
                    app(MediaStorage::class)->cleanup($prepared->disk, $paths);
                }
            }
            // Preserve staged originals so the publication can be retried.
            throw $exception;
        }

        Storage::disk('local')->deleteDirectory('post-publication/'.$publication->id);

        return $post;
    }

    private function assertAuthorCanPublish(?Actor $actor): void
    {
        if ($actor === null || ! $actor->isLocal() || $actor->status !== Actor::STATUS_ACTIVE) {
            throw new \RuntimeException('L\'autore del post in attesa non puo\' piu\' pubblicare.');
        }

        ContentCreationGuard::ensureAllowed($actor);
    }
}

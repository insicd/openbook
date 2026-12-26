<?php

namespace App\Application\Services;

use App\Domain\Communities\Community;
use App\Domain\Locations\GeoCity;
use App\Domain\Locations\PostLocation;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\ContentParser;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Mention;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostAttachment;
use App\Domain\Posts\PostGenerator;
use App\Federation\Actors\Actor;
use App\Federation\Delivery\ActivityDelivery;
use App\Federation\Serialization\ActivitySerializer;
use App\Infrastructure\Media\MediaUploader;
use App\Infrastructure\Media\PreparedMedia;
use App\Infrastructure\Media\UploadedPhotoExif;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Orchestra la pubblicazione di un post: crea la riga in "posts", carica gli
 * eventuali allegati immagine, estrae e collega hashtag/menzioni, e notifica
 * gli attori locali menzionati. Tutto in una singola transazione, cosi' un
 * upload fallito non lascia mai un post parzialmente creato. Se l'autore e'
 * locale, il post viene anche consegnato come attivita' "Create" ai
 * destinatari federati appropriati (sezione {@see ActivityDelivery::deliverContent()}).
 * Una modifica ({@see self::update()}) ricalcola hashtag/menzioni, marca
 * {@see Post::$edited_at} e consegna un "Update" alla stessa audience.
 * Una citazione (quoted_post_id) conta anche come condivisione sul post
 * originale via {@see AnnounceManager}: stesso contatore della share diretta,
 * senza una seconda notifica "ha condiviso" (resta solo TYPE_QUOTE).
 *
 * Post verso una community locale (Fase 5 / FEP-1b12): il Group locale
 * ritrasmette con Announce ai propri follower senza notificare l'autore.
 * Verso una community remota: menzione + audience + consegna Create all'inbox
 * del Group (il server remoto ritrasmette se l'autore e' membro).
 */
final class PostComposer
{
    public function __construct(
        private readonly MediaUploader $mediaUploader,
        private readonly ContentParser $contentParser,
        private readonly NotificationCreator $notificationCreator,
        private readonly ActivityDelivery $delivery,
        private readonly AnnounceManager $announceManager,
        private readonly FollowManager $followManager,
        private readonly LocalCommunityIngester $communityIngester,
        private readonly LocalPollPublisher $pollPublisher,
    ) {}

    /**
     * @param  array{title?: ?string, sensitive?: bool, content_warning?: ?string, body: string, generator?: array{name?: ?string, platform?: ?string, version?: ?string}, visibility?: string, language?: ?string, quoted_post_id?: ?string, community_id?: ?string, addressed_group_actor_id?: ?string, images?: array<int, UploadedFile>, prepared_media?: array<int, PreparedMedia>, prepared_exif?: array<int, array<string, string>>, alt_texts?: array<int, ?string>, exif_overrides?: array<int, array<string, string>>}  $data
     */
    public function compose(Actor $author, array $data): Post
    {
        ContentCreationGuard::ensureAllowed($author);

        $pollDefinition = $this->pollPublisher->definitionFor($author, $data);
        $images = $data['images'] ?? [];
        $preparedMedia = $data['prepared_media'] ?? [];
        $maxAttachments = (int) config('openbook.media.max_attachments_per_post');

        if (count($images) + count($preparedMedia) > $maxAttachments) {
            throw new InvalidArgumentException("Puoi allegare al massimo {$maxAttachments} file per post.");
        }

        $quotedPost = $this->resolveQuotedPost($author, $data['quoted_post_id'] ?? null);
        $community = $this->resolveCommunity($author, $data['community_id'] ?? null);
        $addressedGroup = $this->resolveAddressedGroup($author, $data['addressed_group_actor_id'] ?? null);

        if ($community !== null && $addressedGroup !== null) {
            throw new InvalidArgumentException(__('openbook.communities.errors.addressed_and_local'));
        }

        $post = DB::transaction(function () use ($author, $data, $images, $preparedMedia, $quotedPost, $community, $addressedGroup, $pollDefinition) {
            $post = Post::query()->create([
                'actor_id' => $author->id,
                'community_id' => $community?->id,
                'quoted_post_id' => $quotedPost?->id,
                'title' => $data['title'] ?? null,
                'sensitive' => ($data['sensitive'] ?? false) || filled($data['content_warning'] ?? null),
                'content_warning' => $data['content_warning'] ?? null,
                'body' => $data['body'],
                'language' => $data['language'] ?? null,
                // Anche se il composer manda "public", i post in community
                // privata restano chiusi via Post::scopeVisibleTo e non
                // vengono federati come as:Public (NoteSerializer / delivery).
                'visibility' => $data['visibility'] ?? Post::VISIBILITY_PUBLIC,
                'status' => Post::STATUS_PUBLISHED,
                'published_at' => now(),
            ]);

            if (isset($data['generator'])) {
                PostGenerator::recordFor($post, $data['generator']);
            }

            if ($pollDefinition !== null) {
                $this->pollPublisher->create($post, $pollDefinition);
            }

            $this->attachUploads($post, $author, $data);
            $preparedExif = ! empty($data['prepared_exif']) && UploadedPhotoExif::enabled($author)
                ? $data['prepared_exif'] : [];
            $positionOffset = count($images);

            foreach (array_values($preparedMedia) as $position => $prepared) {
                if (! $prepared instanceof PreparedMedia) {
                    throw new InvalidArgumentException('Allegato preparato non valido.');
                }

                $media = $this->mediaUploader->storePrepared($prepared, $author);

                PostAttachment::query()->create([
                    'post_id' => $post->id,
                    'media_id' => $media->id,
                    'position' => $positionOffset + $position,
                    'exif' => $preparedExif[$position] ?? null,
                ]);
            }

            $this->attachHashtags($post);
            $this->attachMentions($post, $author);
            $this->syncLocation($post, $data['location_id'] ?? null);

            if ($addressedGroup !== null) {
                $this->ensureMention($post, $addressedGroup);
            }

            if ($quotedPost !== null) {
                $this->notificationCreator->notify(
                    $quotedPost->actor,
                    Notification::TYPE_QUOTE,
                    $author,
                    $post,
                );
            }

            if ($community !== null) {
                $community->increment('posts_count');
            }

            app(HashtagStats::class)->changed([], $post);

            return $post;
        });

        if ($quotedPost !== null) {
            $this->announceManager->announce($author, $quotedPost, notify: false, direct: false);
        }

        if ($community !== null) {
            $community->loadMissing('actor');
            $this->announceManager->announce($community->actor, $post, notify: false, direct: false);
            $this->communityIngester->notifyMembers($community, $author, $post);
        }

        if ($author->isLocal()) {
            $post->load(['mentions.actor', 'quotedPost', 'community.actor']);

            // Community privata: niente Create ai follower dell'autore.
            // I membri remoti del Group ricevono l'Announce del Group.
            // Le Question usano il fan-out durevole preparato dal processore dei sondaggi.
            if (! ($community?->is_private) && $post->poll === null) {
                $extraTargets = $addressedGroup !== null ? [$addressedGroup] : [];
                $this->delivery->deliverContent($post, ActivitySerializer::create($post), $extraTargets);
            }
        }

        return $post;
    }

    /**
     * Aggiorna un post locale dell'autore: testo, titolo, avviso, visibilita'
     * e eventuali nuovi allegati (gli esistenti restano). Community, citazione
     * e conversazione non si cambiano. Dopo il salvataggio si federa un
     * Update verso la stessa audience del Create.
     *
     * @param  array{title?: ?string, sensitive?: bool, content_warning?: ?string, body: string, visibility?: string, language?: ?string, images?: array<int, UploadedFile>, alt_texts?: array<int, ?string>}  $data
     */
    public function update(Actor $author, Post $post, array $data): Post
    {
        if ($post->actor_id !== $author->id) {
            throw new InvalidArgumentException('Puoi modificare solo i tuoi post.');
        }

        if ($post->isRemote() || ! $post->isPublished() || $post->isDirectMessage()) {
            throw new InvalidArgumentException('Questo post non puo\' essere modificato.');
        }

        $post->loadMissing(['media', 'mentions.actor', 'community.actor']);
        $previousVisibility = $post->visibility;

        $images = $data['images'] ?? [];
        $maxAttachments = (int) config('openbook.media.max_attachments_per_post');
        $existingCount = $post->media->count();

        if ($existingCount + count($images) > $maxAttachments) {
            throw new InvalidArgumentException("Puoi allegare al massimo {$maxAttachments} file per post.");
        }

        $post = DB::transaction(function () use ($author, $post, $data, $existingCount) {
            $post = Post::query()->lockForUpdate()->findOrFail($post->id);
            if ($post->actor_id !== $author->id || ! $post->isPublished()) {
                throw new InvalidArgumentException('Questo post non puo\' essere modificato.');
            }
            $post->load(['mentions.actor', 'community.actor']);
            $statsBefore = app(HashtagStats::class)->snapshot($post);
            $this->pollPublisher->recordPostUpdate($post, $data);
            $post->update([
                'title' => $data['title'] ?? null,
                // Preserve flag-only warnings when the caller omits the flag.
                'sensitive' => ($data['sensitive'] ?? ($post->sensitive && blank($post->content_warning)))
                    || filled($data['content_warning'] ?? null),
                'content_warning' => $data['content_warning'] ?? null,
                'body' => $data['body'],
                'language' => $data['language'] ?? $post->language,
                'visibility' => $data['visibility'] ?? $post->visibility,
                'edited_at' => now(),
            ]);

            $this->attachUploads($post, $author, $data, $existingCount);

            $this->attachHashtags($post);
            $this->syncMentions($post, $author);
            $this->syncLocation($post, $data['location_id'] ?? null);

            app(HashtagStats::class)->changed($statsBefore, $post);

            return $post->fresh() ?? $post;
        });

        if ($author->isLocal() && $post->poll === null) {
            $post->load(['mentions.actor', 'quotedPost', 'community.actor', 'media']);

            $addressedGroup = $post->mentions
                ->map(fn ($mention) => $mention->actor)
                ->first(fn (?Actor $actor) => $actor !== null && $actor->isGroup() && ! $actor->isLocal());

            $extraTargets = $addressedGroup !== null ? [$addressedGroup] : [];
            $relayActivity = match (true) {
                $previousVisibility !== Post::VISIBILITY_PUBLIC && $post->visibility === Post::VISIBILITY_PUBLIC => ActivitySerializer::create($post),
                $previousVisibility === Post::VISIBILITY_PUBLIC && $post->visibility !== Post::VISIBILITY_PUBLIC => ActivitySerializer::delete($post),
                default => null,
            };
            $this->delivery->deliverContent(
                $post,
                ActivitySerializer::update($post),
                $extraTargets,
                $relayActivity,
            );
        }

        return $post;
    }

    private function attachUploads(Post $post, Actor $author, array $data, int $offset = 0): void
    {
        $images = array_values($data['images'] ?? []);
        $exif = UploadedPhotoExif::collect($author, $images, $data['exif_overrides'] ?? []);
        foreach ($images as $position => $file) {
            $media = $this->mediaUploader->store($file, $author, $data['alt_texts'][$position] ?? null);
            PostAttachment::query()->create([
                'post_id' => $post->id,
                'media_id' => $media->id,
                'position' => $offset + $position,
                'exif' => $exif[$position] ?? null,
            ]);
        }
    }

    private function syncLocation(Post $post, mixed $cityId): void
    {
        if ($cityId === null || $cityId === '') {
            $post->location()->delete();

            return;
        }

        $city = GeoCity::query()->findOrFail((int) $cityId);

        PostLocation::query()->updateOrCreate(
            ['post_id' => $post->id],
            [
                'geo_city_id' => $city->geoname_id,
                'name' => $city->name,
                'admin1_name' => $city->admin1_name,
                'country_code' => $city->country_code,
                'country_name' => $city->country_name,
                'latitude' => $city->latitude,
                'longitude' => $city->longitude,
                'source' => 'local',
            ],
        );
    }

    private function resolveCommunity(Actor $author, ?string $communityId): ?Community
    {
        if ($communityId === null || $communityId === '') {
            return null;
        }

        $community = Community::query()->with('actor')->whereKey($communityId)->first();

        if ($community === null) {
            throw new InvalidArgumentException(__('openbook.communities.errors.not_found'));
        }

        $isOwner = $author->user_id !== null && $community->owner_user_id === $author->user_id;

        if (! $isOwner && ! $community->isMember($author)) {
            throw new InvalidArgumentException(__('openbook.communities.errors.not_a_member'));
        }

        return $community;
    }

    private function resolveAddressedGroup(Actor $author, ?string $actorId): ?Actor
    {
        if ($actorId === null || $actorId === '') {
            return null;
        }

        $group = Actor::query()->with('endpoints')->whereKey($actorId)->first();

        if ($group === null || ! $group->isGroup() || ! $group->isActive()) {
            throw new InvalidArgumentException(__('openbook.communities.errors.remote_group_not_found'));
        }

        if ($group->isLocal()) {
            throw new InvalidArgumentException(__('openbook.communities.errors.use_local_community'));
        }

        if (! $this->followManager->isFollowing($author, $group)) {
            throw new InvalidArgumentException(__('openbook.communities.errors.not_a_member'));
        }

        RemoteInteractionGuard::assertAllowed($author, $group);

        return $group;
    }

    private function resolveQuotedPost(Actor $author, ?string $quotedPostId): ?Post
    {
        if ($quotedPostId === null || $quotedPostId === '') {
            return null;
        }

        $quoted = Post::find($quotedPostId);
        RemoteInteractionGuard::assertAllowed($author, $quoted?->actor);
        if (! $quoted?->isQuotable()) {
            throw new InvalidArgumentException(__('openbook.composer.quote_unavailable'));
        }

        return $quoted;
    }

    private function attachHashtags(Post $post): void
    {
        $names = $this->contentParser->extractHashtagNames($post->body);

        $hashtagIds = $names->map(function (string $name) {
            return Hashtag::query()->firstOrCreate(['name' => $name])->id;
        });

        $post->hashtags()->sync($hashtagIds);
    }

    private function attachMentions(Post $post, Actor $author): void
    {
        $this->syncMentions($post, $author, notifyNew: true);
    }

    /**
     * Allinea le menzioni al testo attuale. I Group gia' collegati (community
     * remota) restano anche se non compaiono nel body. Le menzioni nuove
     * notificano; quelle rimosse dal testo vengono cancellate.
     */
    private function syncMentions(Post $post, Actor $author, bool $notifyNew = true): void
    {
        $mentionedActors = $this->contentParser->extractMentionedActors($post->body)
            ->filter(fn (Actor $actor) => $actor->id !== $author->id && ! ActorBlocks::between($author, $actor))
            ->unique('id')
            ->values();

        $keepIds = $mentionedActors->pluck('id');

        $protectedGroupIds = $post->mentions
            ->map(fn ($mention) => $mention->actor)
            ->filter(fn (?Actor $actor) => $actor !== null && $actor->isGroup())
            ->pluck('id');

        $keepIds = $keepIds->concat($protectedGroupIds)->unique()->values();

        $alreadyIds = $post->mentions->pluck('actor_id');

        foreach ($mentionedActors as $actor) {
            $isNew = ! $alreadyIds->contains($actor->id);
            $this->ensureMention($post, $actor);

            if ($notifyNew && $isNew && $actor->isLocal() && $actor->isPerson()) {
                $this->notificationCreator->notify($actor, Notification::TYPE_MENTION, $author, $post);
            }
        }

        Mention::query()
            ->where('mentionable_type', $post->getMorphClass())
            ->where('mentionable_id', $post->id)
            ->whereNotIn('actor_id', $keepIds)
            ->delete();
    }

    private function ensureMention(Post $post, Actor $actor): void
    {
        $exists = Mention::query()
            ->where('mentionable_type', $post->getMorphClass())
            ->where('mentionable_id', $post->id)
            ->where('actor_id', $actor->id)
            ->exists();

        if ($exists) {
            return;
        }

        Mention::query()->create([
            'mentionable_type' => $post->getMorphClass(),
            'mentionable_id' => $post->id,
            'actor_id' => $actor->id,
        ]);
    }
}

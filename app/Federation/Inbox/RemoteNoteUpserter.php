<?php

namespace App\Federation\Inbox;

use App\Application\Services\DeliverySource;
use App\Application\Services\DeliveryStats;
use App\Application\Services\DirectMessageLinker;
use App\Application\Services\DomainBlockManager;
use App\Application\Services\HashtagStats;
use App\Application\Services\NotificationCreator;
use App\Application\Services\RemoteLocationEnricher;
use App\Domain\Comments\Comment;
use App\Domain\Locations\PostLocation;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Mention;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use App\Federation\Actors\RemoteActorResolver;
use App\Federation\Outbox\RemoteOutboxFetcher;
use App\Federation\Polls\RemotePollDocument;
use App\Federation\Polls\RemotePollSynchronizer;
use App\Federation\Posts\RemoteReactionCountSync;
use App\Federation\Replies\RemoteRepliesFetcher;
use App\Federation\Serialization\NoteSerializer;
use App\Federation\Support\ActivityPubTimestamp;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Throwable;

/**
 * Salva (creando o aggiornando) la rappresentazione locale di una Note o
 * Page remota, in cache come {@see Post} o {@see Comment}: logica condivisa
 * da {@see InboxActivityProcessor}, {@see RemoteOutboxFetcher} e
 * {@see RemoteRepliesFetcher}, cosi' che le strade producano sempre lo
 * stesso risultato. Lemmy usa "Page" per i post di community; i commenti
 * restano "Note".
 *
 * Le citazioni remote ({@code quoteUrl} / FEP-044f {@code quote} / Misskey)
 * risolvono il post citato in {@see Post::$quoted_post_id} e tolgono dal
 * corpo il fallback testuale "RE: …" / link nudo.
 */
final class RemoteNoteUpserter
{
    public function __construct(
        private readonly NotificationCreator $notificationCreator,
        private readonly DirectMessageLinker $directMessageLinker,
        private readonly RemoteAttachmentIngester $attachments,
        private readonly RemoteNoteDocumentFetcher $noteDocumentFetcher,
        private readonly RemoteActorResolver $remoteActorResolver,
        private readonly RemotePollSynchronizer $polls,
        private readonly DomainBlockManager $domainBlocks,
        private readonly DeliveryStats $deliveryStats,
        private readonly RemoteLocationEnricher $locations,
    ) {}

    /**
     * @param  array<string, mixed>  $note
     */
    public function upsertPost(
        array $note,
        string $noteUri,
        Actor $actor,
        string $body,
        Carbon $publishedAt,
        bool $notifyMentions = true,
        bool $resolveQuote = true,
        ?Post $directMessageThreadParent = null,
        ?InboxItem $source = null,
        ?DeliverySource $delivery = null,
        bool $trackDelivery = true,
        ?array $receivedVia = null,
        bool $requireNewerPublicRevision = false,
        bool $notifyDirectMessage = true,
    ): ?Post {
        $post = DB::transaction(fn (): ?Post => $this->upsertPostWithinTransaction(
            $note,
            $noteUri,
            $actor,
            $body,
            $publishedAt,
            $notifyMentions,
            $resolveQuote,
            $directMessageThreadParent,
            $source,
            $receivedVia,
            $requireNewerPublicRevision,
            $notifyDirectMessage,
        ));
        if ($trackDelivery && $post !== null) {
            $this->deliveryStats->record($post, $delivery ?? new DeliverySource);
        }

        return $post;
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function upsertPostWithinTransaction(
        array $note,
        string $noteUri,
        Actor $actor,
        string $body,
        Carbon $publishedAt,
        bool $notifyMentions,
        bool $resolveQuote,
        ?Post $directMessageThreadParent,
        ?InboxItem $source,
        ?array $receivedVia,
        bool $requireNewerPublicRevision,
        bool $notifyDirectMessage,
    ): ?Post {
        /** @var Post $post */
        $post = Post::query()->where('uri', $noteUri)->lockForUpdate()->first() ?? new Post(['uri' => $noteUri]);
        $wasNew = ! $post->exists;
        $pollDocument = null;
        $poll = $wasNew ? null : $post->poll()->lockForUpdate()->first();
        if ($poll !== null && ! RemotePostObject::hasType($note['type'] ?? null, 'Question')) {
            return null;
        }
        if (RemotePostObject::hasType($note['type'] ?? null, 'Question')) {
            if ($actor->isLocal() || ($note['id'] ?? null) !== $noteUri
                || RemotePostObject::inReplyToTarget($note) !== null
                || $this->domainBlocks->isBlockedUrl($noteUri) || $this->domainBlocks->isBlockedUrl($actor->uri)
                || ! RemotePostObject::authorMatches($note['attributedTo'] ?? null, $actor->uri)
                || (! $wasNew && ($post->actor_id !== $actor->id || ! $post->isPublished()))) {
                return null;
            }
            try {
                $pollDocument = RemotePollDocument::fromArray($note);
            } catch (InvalidArgumentException) {
                return null;
            }
            if ($poll !== null && ! $this->polls->accepts($poll, $pollDocument, $source)) {
                return null;
            }
        }

        $remoteUpdatedAt = $this->remoteUpdatedAt($note, requireExplicitUpdate: $requireNewerPublicRevision);

        if (! $wasNew
            && $post->remote_updated_at !== null
            && $remoteUpdatedAt !== null
            && $remoteUpdatedAt->lessThan($post->remote_updated_at)) {
            return $pollDocument !== null || $requireNewerPublicRevision ? null : $post;
        }

        $visibility = null;
        if ($requireNewerPublicRevision) {
            $previousRevision = $post->remote_updated_at ?? $post->published_at;
            $visibility = $this->visibilityFromAudience($note);
            if ($wasNew || ! $post->isPublished() || $post->actor_id !== $actor->id
                || ! in_array($post->visibility, [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED], true)
                || $visibility !== $post->visibility
                || $remoteUpdatedAt === null || $previousRevision === null
                || $remoteUpdatedAt->lessThanOrEqualTo($previousRevision)) {
                return null;
            }

            $publishedAt = $post->published_at ?? $publishedAt;
        }

        $quotedPost = null;
        $quoteUri = null;

        if ($resolveQuote) {
            $quoteUri = RemotePostObject::quoteUri($note);
            $quotedPost = $this->resolveQuotedPost($note, $noteUri);

            if ($quotedPost !== null && filled($quotedPost->uri)) {
                $body = RemotePostObject::stripQuoteFallbackFromBody($body, $quotedPost->uri);
            } elseif ($quoteUri !== null) {
                $body = RemotePostObject::stripQuoteFallbackFromBody($body, $quoteUri);
            }
        }

        $sensitive = (bool) ($note['sensitive'] ?? false);

        $visibility ??= $this->visibilityFromAudience($note);

        if ($directMessageThreadParent !== null && $directMessageThreadParent->visibility === Post::VISIBILITY_DIRECT) {
            $visibility = Post::VISIBILITY_DIRECT;
        } elseif (RemotePostObject::isExplicitDirectMessage($note)) {
            $visibility = Post::VISIBILITY_DIRECT;
        } elseif ($directMessageThreadParent !== null && $directMessageThreadParent->conversation_id !== null) {
            $visibility = Post::VISIBILITY_DIRECT;
        }

        $attributes = [
            'actor_id' => $actor->id,
            'title' => RemotePostObject::title($note),
            'remote_video' => $actor->isLocal() ? null : PeerTubeVideo::fromDocument($note, $noteUri, $actor->uri),
            'content_warning' => $sensitive ? (is_string($note['summary'] ?? null) ? mb_substr($note['summary'], 0, 255) : null) : null,
            'body' => $body,
            'language' => RemotePostObject::language($note),
            'custom_emojis' => RemoteCustomEmoji::extract($note) ?: null,
            'visibility' => $visibility,
            'status' => Post::STATUS_PUBLISHED,
            'published_at' => $this->sanitizePublishedAt($publishedAt, $post),
            'remote_updated_at' => $remoteUpdatedAt ?? $post->remote_updated_at,
        ];

        if ($resolveQuote) {
            if ($quotedPost !== null) {
                $attributes['quoted_post_id'] = $quotedPost->id;
            } elseif ($quoteUri === null) {
                $attributes['quoted_post_id'] = null;
            }
            // quoteUri presente ma non risolto: lascia l'eventuale citazione gia' in cache.
        }

        $statsBefore = $wasNew ? [] : app(HashtagStats::class)->snapshot($post);
        $post->fill($attributes);

        if ($wasNew) {
            $post->received_via = $receivedVia ?: null;
        }

        if (! $wasNew) {
            $post->edited_at = now();
        }

        $post->save();
        if ($pollDocument !== null) {
            $this->polls->sync($post, $poll, $pollDocument, $note, $source);
        }
        $this->syncLocation($post, $note);

        RemoteReactionCountSync::applyFromNote($post, $note);

        if ($wasNew) {
            $this->attachAudienceRecipients($post, $note, $actor);
            $this->attachTags($post, $note, $notifyMentions);

            if ($post->visibility === Post::VISIBILITY_DIRECT) {
                $this->directMessageLinker->link($post, $actor, $note, $notifyDirectMessage, $directMessageThreadParent);
            }
        } elseif ($post->visibility === Post::VISIBILITY_DIRECT && $post->conversation_id === null) {
            $this->attachAudienceRecipients($post, $note, $actor);
            $this->directMessageLinker->link($post, $actor, $note, false, $directMessageThreadParent);
        }

        $this->syncHashtags($post, $note);
        app(HashtagStats::class)->changed($statsBefore, $post);
        $this->attachments->sync($post, $actor, $note);

        return $post;
    }

    private function sanitizePublishedAt(Carbon $publishedAt, Post $post): Carbon
    {
        $publishedAt = ActivityPubTimestamp::normalize($publishedAt);
        $now = ActivityPubTimestamp::normalize(now());

        if ($publishedAt->lessThanOrEqualTo($now)) {
            return $publishedAt;
        }

        // Un refresh della stessa data errata non deve far risalire il post.
        if ($post->published_at !== null && $post->published_at->lessThanOrEqualTo($now)) {
            return $post->published_at;
        }

        return $now;
    }

    /** @param array<string, mixed> $note */
    private function remoteUpdatedAt(array $note, bool $requireExplicitUpdate): ?Carbon
    {
        foreach ($requireExplicitUpdate ? ['updated'] : ['updated', 'published'] as $field) {
            $value = $note[$field] ?? null;

            if (! is_string($value) || $value === '') {
                continue;
            }

            try {
                return ActivityPubTimestamp::parse($value);
            } catch (Throwable) {
                // Un timestamp non valido non deve impedire l'interoperabilita'.
            }
        }

        return null;
    }

    /** @param array<string, mixed> $note */
    private function syncLocation(Post $post, array $note): void
    {
        $location = RemotePostObject::location($note);

        if ($location === null) {
            $post->location()->delete();

            return;
        }

        $enriched = $this->locations->enrich([
            ...$location,
            'region' => $location['admin1_name'],
        ]);
        PostLocation::query()->updateOrCreate(
            ['post_id' => $post->id],
            [...$location,
                'geo_city_id' => $enriched['geo_city_id'],
                'admin1_name' => $enriched['region'],
                'country_code' => $enriched['country_code'],
                'country_name' => $enriched['country_name'],
                'source' => 'remote',
            ],
        );
    }

    /**
     * @param  array<string, mixed>  $note
     */
    private function resolveQuotedPost(array $note, string $quotingUri): ?Post
    {
        $quoteUri = RemotePostObject::quoteUri($note);

        if ($quoteUri === null || $quoteUri === '' || $quoteUri === $quotingUri) {
            return null;
        }

        $existing = Post::query()->where('uri', $quoteUri)->first();

        if ($existing !== null) {
            return $existing;
        }

        $document = RemotePostObject::embeddedQuote($note);
        $embedded = $document !== null;

        if ($document === null) {
            $document = $this->noteDocumentFetcher->fetch($quoteUri);
        }

        if ($document === null || ! RemotePostObject::isPostable($document['type'] ?? null)) {
            Log::channel('single')->debug('federation.quote_unresolved', [
                'quoting_uri' => $quotingUri,
                'quote_uri' => $quoteUri,
            ]);

            return null;
        }

        // Solo post di primo livello: una risposta citata senza thread in
        // cache non ha senso come card annidata.
        if (($document['inReplyTo'] ?? null) !== null) {
            return null;
        }

        if ($embedded && RemotePostObject::hasType($document['type'] ?? null, 'Question')) {
            $document = $this->noteDocumentFetcher->fetch($quoteUri);
            if ($document === null || ! RemotePostObject::hasType($document['type'] ?? null, 'Question')) {
                return null;
            }
        }

        $documentUri = is_string($document['id'] ?? null) ? $document['id'] : $quoteUri;

        if ($documentUri === '' || $documentUri === $quotingUri) {
            return null;
        }

        $authorUri = RemotePostObject::primaryAuthorUri($document['attributedTo'] ?? null);

        if ($authorUri === null) {
            return null;
        }

        $author = $this->remoteActorResolver->resolveByUri($authorUri);

        if ($author === null) {
            return null;
        }

        $visibility = $this->visibilityFromAudience($document);

        if (! in_array($visibility, [Post::VISIBILITY_PUBLIC, Post::VISIBILITY_UNLISTED], true)) {
            return null;
        }

        $body = RemotePostObject::body($document);
        $publishedAt = ActivityPubTimestamp::parse(
            isset($document['published']) && is_string($document['published']) ? $document['published'] : null,
        );

        // Un solo livello: non risolvere citazioni annidate del post citato.
        return $this->upsertPost(
            $document,
            $documentUri,
            $author,
            $body,
            $publishedAt,
            notifyMentions: false,
            resolveQuote: false,
            trackDelivery: false,
        );
    }

    /**
     * @param  array<string, mixed>  $note
     */
    public function upsertComment(array $note, string $noteUri, Actor $actor, string $body, ?Post $parentPost, ?Comment $parentComment, bool $notifyMentions = true): ?Comment
    {
        if (RemotePostObject::isPollVote($note)) {
            return null;
        }

        if ($parentComment === null && $parentPost !== null && $parentPost->conversation_id !== null) {
            return null;
        }

        if ($parentComment === null && $parentPost !== null && $parentPost->visibility === Post::VISIBILITY_DIRECT) {
            return null;
        }

        if ($parentComment === null && RemotePostObject::isExplicitDirectMessage($note) && RemotePostObject::inReplyToTarget($note) !== null) {
            return null;
        }

        $postId = $parentComment?->post_id ?? $parentPost?->id;

        if ($postId === null) {
            return null;
        }

        /** @var Comment $comment */
        $comment = Comment::query()->where('uri', $noteUri)->first() ?? new Comment(['uri' => $noteUri]);
        $wasNew = ! $comment->exists;
        if (! $wasNew && (! $comment->isPublished() || $comment->post_id !== $postId
            || $comment->parent_comment_id !== $parentComment?->id || $comment->actor_id !== $actor->id)) {
            return null;
        }

        $published = $note['published'] ?? null;

        if (is_string($published) && $published !== '') {
            $comment->created_at = ActivityPubTimestamp::parse($published);
        }

        $comment->fill([
            'post_id' => $postId,
            'parent_comment_id' => $parentComment?->id,
            'actor_id' => $actor->id,
            'body' => $body,
            'language' => RemotePostObject::language($note),
            'custom_emojis' => RemoteCustomEmoji::extract($note) ?: null,
            'status' => Comment::STATUS_PUBLISHED,
        ]);

        if (! $wasNew) {
            $comment->edited_at = now();
        }

        $comment->save();

        if ($wasNew) {
            Post::query()->whereKey($postId)->increment('comments_count');
            if ($parentComment !== null) {
                $parentComment->increment('replies_count');
                if ($notifyMentions) {
                    $this->notificationCreator->notify($parentComment->actor, Notification::TYPE_REPLY, $actor, $comment);
                }
            } elseif ($parentPost !== null) {
                if ($notifyMentions) {
                    $this->notificationCreator->notify($parentPost->actor, Notification::TYPE_COMMENT, $actor, $comment);
                }
            }

            $this->attachTags($comment, $note, $notifyMentions);
        }

        $this->attachments->sync($comment, $actor, $note);

        return $comment;
    }

    /**
     * Deduce la visibilita' locale a partire dagli indirizzi "to"/"cc" di una
     * Note remota, rispecchiando la logica inversa di {@see NoteSerializer}.
     *
     * ActivityStreams consente valori singoli al posto di array: GoToSocial
     * (e altri) spesso inviano `"to": "https://www.w3.org/ns/activitystreams#Public"`
     * come stringa. Se non li normalizziamo, una Note pubblica viene trattata
     * come diretta e scartata dai fetch di replies/outbox.
     *
     * @param  array<string, mixed>  $note
     */
    public function visibilityFromAudience(array $note): string
    {
        if (RemotePostObject::isExplicitDirectMessage($note)) {
            return Post::VISIBILITY_DIRECT;
        }

        $to = $this->audienceList($note['to'] ?? null);
        $cc = $this->audienceList($note['cc'] ?? null);

        if ($this->addressesPublic($to)) {
            return Post::VISIBILITY_PUBLIC;
        }

        if ($this->addressesPublic($cc)) {
            return Post::VISIBILITY_UNLISTED;
        }

        if ($this->isDirectAudience($to, $cc)) {
            return Post::VISIBILITY_DIRECT;
        }

        if ($to === [] && $cc === []) {
            return Post::VISIBILITY_DIRECT;
        }

        return Post::VISIBILITY_FOLLOWERS;
    }

    /**
     * Audience con soli destinatari specifici (stile DM Mastodon), senza Public
     * ne' collection followers.
     *
     * @param  list<string>  $to
     * @param  list<string>  $cc
     */
    private function isDirectAudience(array $to, array $cc): bool
    {
        $all = array_merge($to, $cc);

        if ($all === []) {
            return false;
        }

        foreach ($all as $address) {
            if ($this->addressesPublic([$address]) || $this->isFollowersCollection($address) || $this->isGroupActorUri($address)) {
                return false;
            }
        }

        return true;
    }

    private function isGroupActorUri(string $address): bool
    {
        return Actor::query()->where('uri', $address)->where('type', Actor::TYPE_GROUP)->exists();
    }

    private function isFollowersCollection(string $address): bool
    {
        return str_ends_with($address, '/followers');
    }

    /**
     * @return list<string>
     */
    private function audienceList(mixed $value): array
    {
        if (is_string($value) && $value !== '') {
            return [$value];
        }

        if (! is_array($value)) {
            return [];
        }

        $addresses = [];

        foreach ($value as $item) {
            if (is_string($item) && $item !== '') {
                $addresses[] = $item;
            }
        }

        return $addresses;
    }

    /**
     * @param  list<string>  $addresses
     */
    private function addressesPublic(array $addresses): bool
    {
        foreach ($addresses as $address) {
            if (in_array($address, [
                NoteSerializer::PUBLIC_STREAM,
                'as:Public',
                'Public',
            ], true)) {
                return true;
            }
        }

        return false;
    }

    private function syncHashtags(Post $post, array $note): void
    {
        $ids = [];
        foreach (is_array($note['tag'] ?? null) ? $note['tag'] : [] as $tag) {
            if (! is_array($tag) || ($tag['type'] ?? null) !== 'Hashtag' || ! is_string($tag['name'] ?? null)) {
                continue;
            }
            $name = Hashtag::normalize($tag['name']);
            if (Hashtag::isValidName($name)) {
                $ids[] = Hashtag::query()->firstOrCreate(['name' => $name])->id;
            }
        }
        $post->hashtags()->sync(array_unique($ids));
    }

    /**
     * Menzioni incorporate nella Note ("tag"): le menzioni di un
     * Actor locale generano anche una notifica, a meno che non si tratti di
     * un recupero massivo di contenuti passati (vedi "$notifyMentions"), nel
     * qual caso notificare oggi una menzione di settimane fa creerebbe solo
     * confusione.
     *
     * @param  array<string, mixed>  $note
     */
    public function attachTags(Post|Comment $target, array $note, bool $notifyMentions = true): void
    {
        $tags = is_array($note['tag'] ?? null) ? $note['tag'] : [];

        foreach ($tags as $tag) {
            if (! is_array($tag)) {
                continue;
            }

            if (($tag['type'] ?? null) === 'Mention' && is_string($tag['href'] ?? null)) {
                $query = Actor::query()->where('uri', $tag['href']);
                if (! $target instanceof Comment) {
                    $query->where('is_local', true);
                }
                $mentionedActor = $query->first();

                if ($mentionedActor === null) {
                    continue;
                }

                $created = Mention::query()->firstOrCreate(
                    [
                        'mentionable_type' => $target->getMorphClass(),
                        'mentionable_id' => $target->id,
                        'actor_id' => $mentionedActor->id,
                    ],
                );

                if ($notifyMentions && $created->wasRecentlyCreated) {
                    if ($target instanceof Post && $target->visibility === Post::VISIBILITY_DIRECT) {
                        continue;
                    }

                    $this->notificationCreator->notify($mentionedActor, Notification::TYPE_MENTION, $target->actor, $target);
                }
            }
        }
    }

    /**
     * Crea menzioni implicite dai campi to/cc (typical Mastodon DM addressing).
     *
     * @param  array<string, mixed>  $note
     */
    private function attachAudienceRecipients(Post $post, array $note, Actor $author): void
    {
        foreach ($this->audienceActorUris($note) as $uri) {
            $actor = Actor::query()->where('uri', $uri)->first();

            if ($actor === null || $actor->id === $author->id) {
                continue;
            }

            Mention::query()->firstOrCreate([
                'mentionable_type' => $post->getMorphClass(),
                'mentionable_id' => $post->id,
                'actor_id' => $actor->id,
            ]);
        }
    }

    /**
     * @param  array<string, mixed>  $note
     * @return list<string>
     */
    private function audienceActorUris(array $note): array
    {
        $uris = [];

        foreach (['to', 'cc'] as $field) {
            foreach ($this->audienceList($note[$field] ?? null) as $address) {
                if ($this->addressesPublic([$address]) || $this->isFollowersCollection($address)) {
                    continue;
                }

                $uris[] = $address;
            }
        }

        return array_values(array_unique($uris));
    }
}

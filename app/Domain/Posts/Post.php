<?php

namespace App\Domain\Posts;

use App\Application\Queries\FeedQuery;
use App\Application\Services\ActorBlocks;
use App\Domain\Collections\Collection;
use App\Domain\Communities\Community;
use App\Domain\Events\Event;
use App\Domain\Locations\PostLocation;
use App\Domain\Messaging\Conversation;
use App\Domain\Polls\Poll;
use App\Domain\Reactions\Announce;
use App\Domain\Reactions\Like;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Infrastructure\Media\Media;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Carbon;

/**
 * Post locale (dominio applicativo). La rappresentazione ActivityStreams
 * (Note, con eventuali allegati Image) e' generata da classi dedicate in
 * App\Federation\Serialization quando la federazione sara' attiva: qui vive
 * solo lo stato applicativo.
 *
 * @property string $id
 * @property string $actor_id
 * @property string|null $conversation_id
 * @property string|null $uri
 * @property string|null $source_uri guid o permalink dell'articolo per i post importati da RSS/Atom
 * @property array{embedUrl: ?string, posterUrl: ?string}|null $remote_video
 * @property array{relay?: string, community?: string, rss?: string}|null $received_via Local first-acquisition provenance
 * @property string|null $quoted_post_id
 * @property string|null $quoted_actor_id
 * @property string|null $quoted_event_id
 * @property string|null $quoted_hashtag_id
 * @property string|null $title
 * @property bool $sensitive
 * @property string|null $content_warning
 * @property string $body
 * @property array<string, string>|null $custom_emojis
 * @property string|null $language
 * @property string $visibility
 * @property string $status
 * @property int $likes_count
 * @property int $comments_count
 * @property int $announces_count
 * @property Carbon $published_at
 * @property Carbon|null $edited_at
 * @property Carbon|null $remote_updated_at Versione dell'oggetto remoto applicata localmente
 * @property Carbon|null $replies_fetched_at ultimo tentativo di recupero della collection replies (post remoti)
 * @property string|null $shared_by_actor_id solo quando la riga proviene da {@see FeedQuery}, che lo valorizza con una subquery su "announces"
 * @property Carbon|null $shared_at vedi $shared_by_actor_id
 * @property-read Actor|null $sharedBy vedi {@see self::attachSharedBy()}
 * @property-read Post|null $quotedPost
 * @property-read Actor|null $quotedActor
 * @property-read Event|null $quotedEvent
 * @property-read Hashtag|null $quotedHashtag
 */
class Post extends Model
{
    use HasUuids;

    public const VISIBILITY_PUBLIC = 'public';

    public const VISIBILITY_UNLISTED = 'unlisted';

    public const VISIBILITY_FOLLOWERS = 'followers';

    public const VISIBILITY_DIRECT = 'direct';

    public const STATUS_PUBLISHED = 'published';

    public const STATUS_DELETED = 'deleted';

    public const GENERATOR_LABEL = 'generator:post_id,software,platform';

    /**
     * Relazioni da eager-loadare insieme a ogni elenco di post, cosi' le
     * citazioni annidate non generano N+1 sul feed / profilo / ricerca.
     *
     * @var list<string>
     */
    public const CARD_RELATIONS = [
        'actor.user.profile',
        'actor.endpoints',
        'poll.options',
        'community.actor',
        'media.variants',
        'hashtags',
        'location',
        'quotedPost.community',
        'quotedPost.actor.user.profile',
        'quotedPost.actor.endpoints',
        'quotedPost.poll.options',
        'quotedPost.media.variants',
        'quotedPost.hashtags',
        'quotedPost.location',
        'quotedEvent.actor.user.profile',
        'quotedEvent.location',
        'quotedEvent.media.variants',
    ];

    /**
     * @var list<string>
     */
    protected $fillable = [
        'actor_id',
        'community_id',
        'conversation_id',
        'uri',
        'source_uri',
        'remote_video',
        'received_via',
        'quoted_post_id',
        'quoted_actor_id',
        'quoted_event_id',
        'quoted_hashtag_id',
        'title',
        'sensitive',
        'content_warning',
        'body',
        'custom_emojis',
        'language',
        'visibility',
        'status',
        'published_at',
        'edited_at',
        'remote_updated_at',
        'replies_fetched_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sensitive' => 'boolean',
            'received_via' => 'array',
            'remote_video' => 'array',
            'published_at' => 'datetime',
            'custom_emojis' => 'array',
            'edited_at' => 'datetime',
            'remote_updated_at' => 'datetime',
            'replies_fetched_at' => 'datetime',
            'likes_count' => 'integer',
            'comments_count' => 'integer',
            'announces_count' => 'integer',
            'shared_at' => 'datetime',
        ];
    }

    public function scopeAfterArrival(Builder $query, Carbon $createdAt, string $messageId): Builder
    {
        return $query->where(function (Builder $query) use ($createdAt, $messageId): void {
            $query->where('created_at', '>', $createdAt)
                ->orWhere(function (Builder $query) use ($createdAt, $messageId): void {
                    $query->where('created_at', $createdAt)->where('id', '>', $messageId);
                });
        });
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function community(): BelongsTo
    {
        return $this->belongsTo(Community::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function isDirectMessage(): bool
    {
        return $this->visibility === self::VISIBILITY_DIRECT && $this->conversation_id !== null;
    }

    /**
     * Post citato o condiviso in un messaggio, anche tramite federazione.
     * nullOnDelete in migration: se l'originale sparisce, la citazione resta
     * come post autonomo senza card annidata.
     */
    public function quotedPost(): BelongsTo
    {
        return $this->belongsTo(self::class, 'quoted_post_id');
    }

    public function isQuote(): bool
    {
        return $this->quoted_post_id !== null;
    }

    /**
     * Profilo condiviso in un messaggio diretto, risolto sull'istanza locale.
     */
    public function quotedActor(): BelongsTo
    {
        return $this->belongsTo(Actor::class, 'quoted_actor_id');
    }

    public function quotedEvent(): BelongsTo
    {
        return $this->belongsTo(Event::class, 'quoted_event_id');
    }

    public function quotedHashtag(): BelongsTo
    {
        return $this->belongsTo(Hashtag::class, 'quoted_hashtag_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(PostAttachment::class)->orderBy('position');
    }

    public function poll(): HasOne
    {
        return $this->hasOne(Poll::class);
    }

    public function generator(): HasOne
    {
        return $this->hasOne(PostGenerator::class);
    }

    public function location(): HasOne
    {
        return $this->hasOne(PostLocation::class);
    }

    public function media(): BelongsToMany
    {
        return $this->belongsToMany(Media::class, 'post_attachments')
            ->withPivot('position', 'exif')
            ->orderBy('post_attachments.position');
    }

    public function hashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class, 'post_hashtags')
            ->where('hashtags.name', '!=', '');
    }

    public function mentions(): MorphMany
    {
        return $this->morphMany(Mention::class, 'mentionable');
    }

    public function likes(): MorphMany
    {
        return $this->morphMany(Like::class, 'likeable');
    }

    public function announces(): HasMany
    {
        return $this->hasMany(Announce::class);
    }

    public function isPublished(): bool
    {
        return $this->status === self::STATUS_PUBLISHED;
    }

    /**
     * Un post "remoto" e' una copia in cache locale di una Note creata da un
     * Actor remoto (arrivata via inbox): riconoscibile perche' possiede un
     * "uri" ActivityPub esplicito, a differenza dei post locali (e delle
     * voci RSS) il cui identificatore canonico e' sempre derivato da
     * "/posts/{id}".
     */
    public function isRemote(): bool
    {
        return $this->uri !== null;
    }

    /** The author's flag, independent of local hashtag rules. */
    public function isSensitive(): bool
    {
        return $this->sensitive || filled($this->content_warning);
    }

    public function hasContentWarning(): bool
    {
        return $this->sensitive || $this->effectiveContentWarning() !== null;
    }

    public function effectiveContentWarning(): ?string
    {
        if (filled($this->content_warning)) {
            return $this->content_warning;
        }

        $forcedHashtags = config('openbook.moderation.forced_content_warning_hashtags', []);

        if (! is_array($forcedHashtags) || $forcedHashtags === []) {
            return null;
        }

        $matches = $this->relationLoaded('hashtags')
            ? $this->hashtags->contains(fn ($hashtag): bool => in_array(mb_strtolower($hashtag->name), $forcedHashtags, true))
            : $this->hashtags()->whereIn('name', $forcedHashtags)->exists();

        return $matches ? __('openbook.posts.forced_content_warning') : null;
    }

    public function wasEdited(): bool
    {
        return $this->edited_at !== null;
    }

    /**
     * Esclude i messaggi privati collegati a una conversazione (/messaggi).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeExcludingPrivateMessages(Builder $query): Builder
    {
        return $query->whereNull('conversation_id');
    }

    /**
     * Applica le regole di visibilita': pubblica e non elencata sono sempre
     * visibili; solo-follower richiede un follow accettato; i post diretti
     * sono visibili solo all'autore e agli attori esplicitamente menzionati
     * (in assenza, per questo milestone, di un vero elenco di destinatari).
     *
     * I post in una community *privata* restano visibili solo all'autore e
     * ai membri accettati del Group, indipendentemente dalla visibility
     * salvata (cosi' non compaiono su profilo/feed di chi non e' iscritto).
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeVisibleTo(Builder $query, ?Actor $viewer): Builder
    {
        return $this->scopeVisibleToActorId($query, $viewer?->id);
    }

    /**
     * Published posts available to a viewer outside private conversations.
     *
     * @param  Builder<Post>  $query
     */
    public function scopeAvailableTo(Builder $query, ?Actor $viewer): Builder
    {
        return $query->where('posts.status', self::STATUS_PUBLISHED)->excludingPrivateMessages()->visibleTo($viewer);
    }

    /** Applies to post quotes, independently of the reader's access to restricted posts. */
    public function isQuotable(): bool
    {
        return $this->isPublished()
            && $this->conversation_id === null
            && in_array($this->visibility, [self::VISIBILITY_PUBLIC, self::VISIBILITY_UNLISTED], true)
            && ! $this->isInPrivateCommunity()
            && $this->actor?->isActive()
            && ! $this->actor->isRemotelySuspended();
    }

    /** @param Builder<Post> $query */
    public function scopePubliclyCollectableBy(Builder $query, string|Expression $curatorId, ?string $remoteAuthority = null): Builder
    {
        return $query->where('posts.visibility', self::VISIBILITY_PUBLIC)
            ->whereHas('actor', function (Builder $author) use ($curatorId, $remoteAuthority): void {
                $author->where(function (Builder $policy) use ($curatorId, $remoteAuthority): void {
                    $policy->whereNull('can_collect')->orWhere('can_collect', 'everyone')
                        ->orWhere(function (Builder $followers) use ($curatorId, $remoteAuthority): void {
                            $followers->where('can_collect', 'followers')->where(function (Builder $eligible) use ($curatorId, $remoteAuthority): void {
                                $eligible->whereIn('actors.id', Follow::query()->select('following_id')
                                    ->where('follower_id', $curatorId)->where('status', Follow::STATUS_ACCEPTED));
                                if ($remoteAuthority !== null) {
                                    // The author's own server can apply this policy even when its follow graph isn't cached here.
                                    $eligible->orWhere(fn (Builder $remote) => $remote->where('actors.is_local', false)->where('actors.domain', $remoteAuthority));
                                }
                            });
                        });
                });
            });
    }

    /**
     * Also accepts a correlated actor ID for maintenance queries, using the
     * same visibility rules as the user-facing feed.
     *
     * @param  Builder<Post>  $query
     * @return Builder<Post>
     */
    public function scopeVisibleToActorId(Builder $query, string|Expression|null $viewerId): Builder
    {
        if (is_string($viewerId)) {
            ActorBlocks::exclude($query, $viewerId, 'posts.actor_id');
        }

        return $query
            ->where(function (Builder $query) use ($viewerId) {
                $query->where('visibility', self::VISIBILITY_PUBLIC)
                    ->orWhere('visibility', self::VISIBILITY_UNLISTED);

                if ($viewerId === null) {
                    return;
                }

                $query->orWhere('actor_id', $viewerId);

                $query->orWhere(function (Builder $query) use ($viewerId) {
                    $query->where('visibility', self::VISIBILITY_FOLLOWERS)
                        ->whereIn('actor_id', function ($sub) use ($viewerId) {
                            $sub->select('following_id')
                                ->from('follows')
                                ->where('follower_id', $viewerId)
                                ->where('status', 'accepted');
                        });
                });

                $query->orWhere(function (Builder $query) use ($viewerId) {
                    $query->where('visibility', self::VISIBILITY_DIRECT)
                        ->whereExists(function ($sub) use ($viewerId) {
                            $sub->selectRaw('1')
                                ->from('mentions')
                                ->whereColumn('mentions.mentionable_id', 'posts.id')
                                ->where('mentions.mentionable_type', 'post')
                                ->where('mentions.actor_id', $viewerId);
                        });
                });
            })
            ->where(function (Builder $query) use ($viewerId) {
                $query->whereDoesntHave('community', fn (Builder $community) => $community->where('is_private', true));

                if ($viewerId === null) {
                    return;
                }

                $query->orWhere('actor_id', $viewerId)
                    ->orWhereHas('community', function (Builder $community) use ($viewerId) {
                        $community->where('is_private', true)
                            ->whereIn('actor_id', function ($sub) use ($viewerId) {
                                $sub->select('following_id')
                                    ->from('follows')
                                    ->where('follower_id', $viewerId)
                                    ->where('status', 'accepted');
                            });
                    });
            });
    }

    public function isInPrivateCommunity(): bool
    {
        $this->loadMissing('community');

        return $this->community !== null && $this->community->is_private;
    }

    /**
     * Annota una collezione di post con lo stato "mi piace/condiviso/salvato da chi
     * sta guardando", con query aggiuntive indipendenti dal
     * numero di post (evita l'N+1 nel rendering del feed). Gli attributi
     * "liked_by_viewer" e "announced_by_viewer" / "direct_announced_by_viewer"
     * e "collected_by_viewer" sono calcolati per la durata della richiesta.
     *
     * @param  iterable<int, Post>  $posts
     */
    public static function annotateViewerState(iterable $posts, ?Actor $viewer): void
    {
        $posts = collect($posts);
        $polls = [];
        foreach ($posts as $post) {
            foreach ([$post, $post->relationLoaded('quotedPost') ? $post->quotedPost : null] as $card) {
                if ($card?->relationLoaded('poll') && $card->poll !== null) {
                    $polls[] = $card->poll;
                }
            }
        }
        Poll::annotateViewerState($polls, $viewer);

        if ($viewer === null || $posts->isEmpty()) {
            foreach ($posts as $post) {
                $post->setAttribute('collected_by_viewer', false);
                $post->setAttribute('liked_by_viewer', false);
                $post->setAttribute('announced_by_viewer', false);
                $post->setAttribute('direct_announced_by_viewer', false);
            }

            return;
        }

        $postIds = $posts->pluck('id');

        $likedIds = Like::query()
            ->where('actor_id', $viewer->id)
            ->where('likeable_type', (new self)->getMorphClass())
            ->whereIn('likeable_id', $postIds)
            ->pluck('likeable_id')
            ->all();

        $announces = Announce::query()
            ->where('actor_id', $viewer->id)
            ->whereIn('post_id', $postIds)
            ->pluck('is_direct', 'post_id');

        $collectedIds = Collection::query()
            ->join('collection_posts', 'collection_posts.collection_id', '=', 'collections.id')
            ->where('collections.actor_id', $viewer->id)
            ->whereIn('collection_posts.post_id', $postIds)
            ->distinct()->pluck('collection_posts.post_id')->flip();

        foreach ($posts as $post) {
            $post->setAttribute('collected_by_viewer', $collectedIds->has($post->id));
            $post->setAttribute('liked_by_viewer', in_array($post->id, $likedIds, true));
            $post->setAttribute('announced_by_viewer', $announces->has($post->id));
            $post->setAttribute('direct_announced_by_viewer', (bool) $announces->get($post->id));
        }
    }

    /**
     * Trasforma "shared_by_actor_id" (colonna virtuale valorizzata da
     * {@see FeedQuery} con una subquery su
     * "announces", presente solo su post che compaiono in un feed/profilo
     * *perche'* qualcuno li ha condivisi) nella relazione "sharedBy" usata
     * dalla card per mostrare "X ha condiviso", con un'unica query
     * indipendentemente dal numero di post (stesso approccio di
     * {@see self::annotateViewerState()}). Una condivisione del proprio
     * stesso post non genera l'indicazione: sarebbe ridondante, il post
     * compare gia' come proprio.
     *
     * @param  iterable<int, Post>  $posts
     */
    public static function attachSharedBy(iterable $posts): void
    {
        $posts = collect($posts);

        $actorIds = $posts
            ->filter(fn (self $post) => $post->shared_by_actor_id !== null && $post->shared_by_actor_id !== $post->actor_id)
            ->pluck('shared_by_actor_id')
            ->unique()
            ->values();

        $actors = $actorIds->isEmpty()
            ? collect()
            : Actor::query()->with('user.profile')->whereIn('id', $actorIds)->get()->keyBy('id');

        foreach ($posts as $post) {
            $sharerId = $post->shared_by_actor_id;
            $post->setRelation('sharedBy', ($sharerId !== null && $sharerId !== $post->actor_id) ? $actors->get($sharerId) : null);
        }
    }
}

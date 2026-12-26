<?php

namespace App\Federation\Actors;

use App\Domain\Accounts\User;
use App\Domain\Communities\Community;
use App\Domain\Events\Event;
use App\Domain\Events\EventAnnounce;
use App\Domain\Events\EventParticipation;
use App\Domain\Feeds\FeedSource;
use App\Domain\Posts\Hashtag;
use App\Domain\Posts\Post;
use App\Domain\Posts\PostBodyRenderer;
use App\Domain\SocialGraph\Follow;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\HtmlString;

/**
 * Rappresentazione unificata di un Actor ActivityPub.
 *
 * Copre sia gli attori locali (oggi solo "person" per gli utenti registrati,
 * in futuro "group" per le community) sia la cache degli attori remoti
 * scoperti tramite federazione. Il campo {@see self::$is_local} distingue
 * senza ambiguita' le due categorie, come richiesto dall'architettura di
 * Openbook: qui vive soltanto la rappresentazione ActivityPub, mai la logica
 * di dominio applicativo (che resta in App\Domain\*).
 *
 * @property string $id
 * @property string|null $user_id
 * @property string $type
 * @property bool $is_local
 * @property string $preferred_username
 * @property string $domain
 * @property string $uri
 * @property string|null $name
 * @property string|null $summary
 * @property array<int, array{label: string, value: string}>|null $links
 * @property list<string>|null $also_known_as
 * @property string|null $moved_to_actor_id
 * @property array<string, string>|null $custom_emojis
 * @property string|null $icon_url
 * @property string|null $image_url
 * @property bool $manually_approves_followers
 * @property bool $discoverable
 * @property bool $indexable
 * @property bool $memorial
 * @property bool $remote_suspended
 * @property string $status
 * @property Carbon|null $deleted_at
 * @property Carbon|null $last_fetched_at
 * @property list<string>|null $featured_post_ids
 * @property Carbon|null $featured_fetched_at
 * @property Carbon|null $featured_collections_fetched_at
 * @property Carbon|null $posts_fetched_at
 * @property Carbon|null $published_at
 * @property int|null $followers_count
 * @property int|null $following_count
 * @property Carbon|null $collections_fetched_at
 * @property Carbon|null $events_fetched_at
 */
class Actor extends Model
{
    use HasUuids;

    public const TYPE_PERSON = 'person';

    public const TYPE_GROUP = 'group';

    public const TYPE_FEED = 'feed';

    public const TYPE_APPLICATION = 'application';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_BLOCKED = 'blocked';

    public const STATUS_PENDING_DELETE = 'pending_delete';

    public const STATUS_DELETED = 'deleted';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'user_id',
        'type',
        'is_local',
        'preferred_username',
        'domain',
        'uri',
        'name',
        'summary',
        'links',
        'also_known_as',
        'moved_to_actor_id',
        'custom_emojis',
        'icon_url',
        'image_url',
        'manually_approves_followers',
        'can_collect',
        'discoverable',
        'indexable',
        'memorial',
        'remote_suspended',
        'status',
        'deleted_at',
        'last_fetched_at',
        'featured_post_ids',
        'featured_fetched_at',
        'posts_fetched_at',
        'published_at',
        'followers_count',
        'following_count',
        'collections_fetched_at',
        'events_fetched_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_local' => 'boolean',
            'memorial' => 'boolean',
            'remote_suspended' => 'boolean',
            'custom_emojis' => 'array',
            'links' => 'array',
            'also_known_as' => 'array',
            'manually_approves_followers' => 'boolean',
            'discoverable' => 'boolean',
            'indexable' => 'boolean',
            'last_fetched_at' => 'datetime',
            'featured_post_ids' => 'array',
            'featured_fetched_at' => 'datetime',
            'featured_collections_fetched_at' => 'datetime',
            'posts_fetched_at' => 'datetime',
            'published_at' => 'datetime',
            'deleted_at' => 'datetime',
            'followers_count' => 'integer',
            'following_count' => 'integer',
            'collections_fetched_at' => 'datetime',
            'events_fetched_at' => 'datetime',
        ];
    }

    public function movedTo(): BelongsTo
    {
        return $this->belongsTo(self::class, 'moved_to_actor_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function community(): HasOne
    {
        return $this->hasOne(Community::class);
    }

    public function feedSource(): HasOne
    {
        return $this->hasOne(FeedSource::class);
    }

    public function key(): HasOne
    {
        return $this->hasOne(ActorKey::class);
    }

    public function endpoints(): HasOne
    {
        return $this->hasOne(ActorEndpoint::class);
    }

    public function posts(): HasMany
    {
        return $this->hasMany(Post::class);
    }

    /** Eventi per i quali questo Actor e' il creator noto della Create. */
    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    /** Eventi che attribuiscono all'Actor un ruolo organizzativo/gestionale. */
    public function attributedEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_attributions')
            ->withPivot('position');
    }

    /** Eventi non pubblici consegnati esplicitamente a questo Actor locale. */
    public function receivedEvents(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_recipients');
    }

    public function eventAnnounces(): HasMany
    {
        return $this->hasMany(EventAnnounce::class);
    }

    public function eventParticipations(): HasMany
    {
        return $this->hasMany(EventParticipation::class);
    }

    /**
     * Hashtag seguiti localmente: non fanno parte del grafo ActivityPub.
     */
    public function followedHashtags(): BelongsToMany
    {
        return $this->belongsToMany(Hashtag::class, 'hashtag_follows')->withTimestamps();
    }

    /**
     * Relazioni di follow in cui questo attore e' il follower (chi segue).
     */
    public function followedRelations(): HasMany
    {
        return $this->hasMany(Follow::class, 'follower_id');
    }

    /**
     * Relazioni di follow in cui questo attore e' seguito (i suoi follower).
     */
    public function followerRelations(): HasMany
    {
        return $this->hasMany(Follow::class, 'following_id');
    }

    public function isLocal(): bool
    {
        return $this->is_local;
    }

    public function hasShareableProfile(): bool
    {
        if (! $this->isActive() || $this->isRemotelySuspended()) {
            return false;
        }

        if (! $this->isLocal()) {
            return true;
        }

        return match ($this->type) {
            self::TYPE_PERSON => $this->user?->isActive() === true,
            self::TYPE_GROUP => $this->community?->is_private === false,
            self::TYPE_FEED => true,
            default => false,
        };
    }

    /** A shared profile is a reference, independent of who may receive a message. */
    public function scopeShareableProfile(Builder $query): void
    {
        $query->where('status', self::STATUS_ACTIVE)->where('remote_suspended', false)
            ->where(function (Builder $profiles): void {
                $profiles->where('is_local', false)
                    ->orWhere('type', self::TYPE_FEED)
                    ->orWhere(fn (Builder $person) => $person->where('type', self::TYPE_PERSON)
                        ->whereHas('user', fn (Builder $user) => $user->where('status', User::STATUS_ACTIVE)))
                    ->orWhere(fn (Builder $group) => $group->where('type', self::TYPE_GROUP)
                        ->whereHas('community', fn (Builder $community) => $community->where('is_private', false)));
            });
    }

    public function isPerson(): bool
    {
        return $this->type === self::TYPE_PERSON;
    }

    public function supportsPersonalBlocks(): bool
    {
        return $this->isPerson() || (! $this->isLocal() && $this->isApplication());
    }

    public function isGroup(): bool
    {
        return $this->type === self::TYPE_GROUP;
    }

    public function isFeed(): bool
    {
        return $this->type === self::TYPE_FEED;
    }

    public function isApplication(): bool
    {
        return $this->type === self::TYPE_APPLICATION;
    }

    /** Cached delivery endpoint; network resolution belongs to ActivityDelivery. */
    public function deliveryInboxUrl(): ?string
    {
        $inbox = $this->endpoints?->shared_inbox ?: $this->endpoints?->inbox;

        return filled($inbox) ? (string) $inbox : null;
    }

    public function isActive(): bool
    {
        return $this->status === self::STATUS_ACTIVE;
    }

    public function isRemotelySuspended(): bool
    {
        return ! $this->isLocal() && $this->remote_suspended;
    }

    public function isSuspended(): bool
    {
        return $this->status === self::STATUS_SUSPENDED;
    }

    public function isBlocked(): bool
    {
        return $this->status === self::STATUS_BLOCKED;
    }

    public function isDeleted(): bool
    {
        return in_array($this->status, [self::STATUS_PENDING_DELETE, self::STATUS_DELETED], true);
    }

    /**
     * Indirizzo federato "username@dominio" (formato WebFinger senza "acct:").
     */
    public function handle(): string
    {
        return sprintf('%s@%s', $this->preferred_username, $this->domain);
    }

    /**
     * Host Threads (Meta): l'outbox ActivityPub non espone i post (solo
     * totalItems o 404). I contenuti arrivano solo via Follow + inbox.
     */
    public function isThreads(): bool
    {
        $domain = strtolower(preg_replace('/^www\./', '', $this->domain) ?? $this->domain);

        return in_array($domain, ['threads.net', 'threads.com'], true);
    }

    /**
     * Identificatore ActivityPub da usare in attivita', firme HTTP e documenti.
     * Per Person e Group locali e' sempre "/users/{username}" (APP_URL),
     * mentre l'Actor tecnico Application usa l'URI stabile "/relay".
     */
    public function activityPubId(): string
    {
        if ($this->isLocal() && $this->isApplication()) {
            return RelayActorUrls::all()['uri'];
        }

        if ($this->isLocal()) {
            return LocalActorUrls::forUsername($this->preferred_username, $this->isGroup())['uri'];
        }

        return $this->uri;
    }

    /**
     * Nome visualizzato uniforme sia per attori locali (profilo utente) sia
     * per attori remoti (campo "name" del documento Actor, aggiornato a ogni
     * fetch da {@see RemoteActorResolver}): permette
     * alle viste di renderizzare autori di post/commenti senza distinguere
     * esplicitamente i due casi.
     */
    public function displayName(): string
    {
        if ($this->isLocal() && $this->isPerson()) {
            $displayName = $this->user?->profile?->display_name;

            return filled($displayName) ? $displayName : $this->preferred_username;
        }

        return filled($this->name) ? $this->name : $this->preferred_username;
    }

    public function displayNameHtml(): HtmlString
    {
        return PostBodyRenderer::renderInlineCustomEmojis($this->displayName(), $this->custom_emojis);
    }

    public function displayNameForText(): string
    {
        $name = PostBodyRenderer::stripInlineCustomEmojis($this->displayName(), $this->custom_emojis);

        return $name !== '' ? $name : $this->preferred_username;
    }

    /**
     * Vedi {@see self::displayName()}: stessa uniformita' per l'avatar.
     */
    public function avatarUrl(): ?string
    {
        if ($this->isLocal() && $this->isPerson()) {
            return $this->user?->profile?->avatarUrl();
        }

        if ($this->isLocal() && $this->isGroup()) {
            return $this->community?->avatarUrl() ?? $this->icon_url;
        }

        return $this->icon_url;
    }

    /**
     * Vedi {@see self::displayName()}: stessa uniformita' per l'immagine di
     * copertina (campo "image" del documento Actor per i profili remoti).
     */
    public function coverUrl(): ?string
    {
        if ($this->isLocal() && $this->isPerson()) {
            return $this->user?->profile?->coverUrl();
        }

        if ($this->isLocal() && $this->isGroup()) {
            return $this->community?->coverUrl() ?? $this->image_url;
        }

        return $this->image_url;
    }

    /**
     * URL della pagina profilo da usare nelle viste HTML: Person locale
     * "/@{username}", Group locale "/c/{slug}", Actor remoto "/attori/{id}".
     */
    public function profileUrl(): string
    {
        if ($this->isLocal() && $this->isGroup()) {
            return route('communities.show', $this->preferred_username);
        }

        if ($this->isLocal()) {
            return route('profile.show', $this->preferred_username);
        }

        return route('actors.show', $this);
    }
}

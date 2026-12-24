<?php

namespace App\Infrastructure\Media;

use App\Domain\Comments\Comment;
use App\Domain\Events\Event;
use App\Domain\Events\EventComment;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Media legato a un contenuto: gestito dall'istanza su disco o object storage,
 * oppure remoto federato ({@see self::$remote_url}, senza download).
 *
 * Per i file locali "path" e' sempre un nome generato casualmente: non deve
 * mai essere costruito a partire da input dell'utente (path traversal).
 *
 * @property string $id
 * @property string $actor_id
 * @property string $disk
 * @property string $path
 * @property string|null $remote_url
 * @property string|null $original_name
 * @property string $mime_type
 * @property int $byte_size
 * @property int|null $width
 * @property int|null $height
 * @property string|null $alt_text
 */
class Media extends Model
{
    use HasUuids;

    public const PREVIEW_SIZE = 900;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'actor_id',
        'disk',
        'path',
        'remote_url',
        'original_name',
        'mime_type',
        'byte_size',
        'width',
        'height',
        'alt_text',
    ];

    protected function casts(): array
    {
        return [
            'byte_size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
        ];
    }

    /** @return array<string, string>|null Data belongs to this post, even when a remote URL is reused. */
    public function photoExif(): ?array
    {
        $json = $this->pivot->exif ?? null;

        return $json === null ? null : json_decode($json, true, flags: JSON_THROW_ON_ERROR);
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_attachments');
    }

    public function comments(): BelongsToMany
    {
        return $this->belongsToMany(Comment::class, 'comment_attachments');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_attachments');
    }

    public function eventComments(): BelongsToMany
    {
        return $this->belongsToMany(EventComment::class, 'event_comment_attachments');
    }

    public function variants(): HasMany
    {
        return $this->hasMany(MediaVariant::class);
    }

    public function getThumbnailAttribute(): ?MediaVariant
    {
        return $this->variants->firstWhere('type', MediaVariant::TYPE_THUMBNAIL);
    }

    private function hdrVariant(): ?MediaVariant
    {
        if ($this->isRemote() || $this->mime_type !== 'image/jpeg') {
            return null;
        }

        return $this->variants->firstWhere('type', MediaVariant::TYPE_HDR);
    }

    public function hdrUrl(): ?string
    {
        $hdr = $this->hdrVariant();

        return $hdr ? app(MediaStorage::class)->url($this, $hdr) : null;
    }

    public function clientUrl(): string
    {
        return $this->hdrUrl() ?? $this->url();
    }

    public function clientMimeType(): string
    {
        return $this->hdrVariant() ? 'image/avif' : $this->mime_type;
    }

    /** @return list<array{string, string}> */
    public function storedFiles(): array
    {
        $files = [[$this->disk, $this->path]];
        foreach ($this->variants as $variant) {
            $files[] = [$variant->disk, $variant->path];
        }

        return $files;
    }

    public function isRemote(): bool
    {
        return filled($this->remote_url);
    }

    public function isVideo(): bool
    {
        return str_starts_with($this->mime_type, 'video/');
    }

    public function isAudio(): bool
    {
        return str_starts_with($this->mime_type, 'audio/');
    }

    public function url(): string
    {
        if ($this->isRemote()) {
            return (string) $this->remote_url;
        }

        return app(MediaStorage::class)->url($this);
    }

    public function thumbnailUrl(): string
    {
        if ($this->isRemote()) {
            return (string) $this->remote_url;
        }

        $thumbnail = $this->thumbnail;

        return $thumbnail ? app(MediaStorage::class)->url($this, $thumbnail) : $this->clientUrl();
    }

    /**
     * URL da usare nel feed: le GIF restano animate (niente miniatura statica).
     */
    public function displayUrl(): string
    {
        if ($this->mime_type === 'image/gif' || $this->isVideo() || $this->isAudio()) {
            return $this->url();
        }

        return $this->thumbnailUrl();
    }
}

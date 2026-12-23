<?php

namespace App\Domain\Posts;

use App\Domain\Events\Event;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * @property string $id
 * @property string $name
 */
class Hashtag extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'name',
    ];

    public static function forMessageShare(string $name, bool $create = false): ?self
    {
        $tag = $create ? self::query()->firstOrCreate(['name' => $name]) : self::query()->where('name', $name)->first();

        // An accent-insensitive collation can match a different tag.
        return $tag?->name === $name ? $tag : null;
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'post_hashtags');
    }

    public function events(): BelongsToMany
    {
        return $this->belongsToMany(Event::class, 'event_hashtags');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(Actor::class, 'hashtag_follows')->withTimestamps();
    }

    /**
     * Normalizza un tag grezzo (con o senza "#") nel formato canonico
     * salvato in "name": minuscolo, senza simbolo.
     */
    public static function normalize(string $raw): string
    {
        return mb_strtolower(ltrim(trim($raw), '#'));
    }

    /**
     * Nome canonico non vuoto, coerente con {@see ContentParser} e i tag
     * ActivityPub accettati in ingresso.
     */
    public static function isValidName(string $name): bool
    {
        return $name !== '' && preg_match('/^[\p{L}\p{N}_]{1,100}$/u', $name) === 1;
    }
}

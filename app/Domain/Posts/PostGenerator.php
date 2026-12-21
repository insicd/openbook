<?php

namespace App\Domain\Posts;

use Illuminate\Database\Eloquent\Model;

class PostGenerator extends Model
{
    public const NAME_LIMIT = 64;

    public const PLATFORM_LIMIT = 32;

    public const VERSION_LIMIT = 32;

    protected $table = 'posts_generator';

    protected $primaryKey = 'post_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['software', 'platform', 'version'];

    public function label(): ?string
    {
        if (blank($this->software)) {
            return null;
        }

        return filled($this->platform) ? $this->software.' ('.$this->platform.')' : $this->software;
    }

    /** @param  array{name?: mixed, platform?: mixed, version?: mixed}  $generator */
    public static function recordFor(Post $post, array $generator): void
    {
        $values = array_filter([
            'software' => self::field($generator['name'] ?? null, self::NAME_LIMIT),
            'platform' => self::field($generator['platform'] ?? null, self::PLATFORM_LIMIT),
            'version' => self::field($generator['version'] ?? null, self::VERSION_LIMIT),
        ], 'filled');

        if ($values !== []) {
            $post->setRelation('generator', $post->generator()->create($values));
        }
    }

    private static function field(mixed $value, int $limit): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        return mb_strlen($value) <= $limit ? $value : null;
    }
}

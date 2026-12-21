<?php

namespace App\Domain\Posts;

use Illuminate\Database\Eloquent\Model;

class PostGenerator extends Model
{
    protected $table = 'posts_generator';

    protected $primaryKey = 'post_id';

    protected $keyType = 'string';

    public $incrementing = false;

    public $timestamps = false;

    protected $fillable = ['software', 'platform', 'version'];

    /** @param  array{name?: ?string, platform?: ?string, version?: ?string}  $generator */
    public static function recordFor(Post $post, array $generator): void
    {
        $values = array_filter([
            'software' => trim($generator['name'] ?? ''),
            'platform' => trim($generator['platform'] ?? ''),
            'version' => trim($generator['version'] ?? ''),
        ], static fn (string $value): bool => $value !== '');

        if ($values !== []) {
            $post->generator()->create($values);
        }
    }
}

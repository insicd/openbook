<?php

namespace App\Domain\Posts;

use App\Infrastructure\Media\Media;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $id
 * @property string $post_id
 * @property string $media_id
 * @property int $position
 * @property array<string, string>|null $exif
 */
class PostAttachment extends Model
{
    use HasUuids;

    /**
     * @var list<string>
     */
    protected $fillable = [
        'post_id',
        'media_id',
        'position',
        'exif',
    ];

    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'exif' => 'array',
        ];
    }

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }
}

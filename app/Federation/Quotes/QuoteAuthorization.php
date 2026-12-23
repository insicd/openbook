<?php

namespace App\Federation\Quotes;

use App\Application\Services\DomainBlockManager;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class QuoteAuthorization extends Model
{
    use HasUuids;

    protected $fillable = ['post_id', 'requester_id', 'request_hash', 'request_uri', 'quote_uri', 'revoked_at'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(Actor::class, 'requester_id');
    }

    public static function allows(Post $post): bool
    {
        return $post->isPublished() && ! $post->isRemote()
            && $post->visibility === Post::VISIBILITY_PUBLIC && $post->conversation_id === null
            && $post->actor?->isLocal() && $post->actor->isActive()
            && ! $post->isInPrivateCommunity();
    }

    public function isValid(): bool
    {
        return $this->revoked_at === null && $this->post !== null && self::allows($this->post)
            && $this->requester?->isActive() && ! $this->requester->isRemotelySuspended()
            && ! app(DomainBlockManager::class)->isBlockedUrl($this->requester->uri);
    }

    public function uri(): string
    {
        return route('quote-authorizations.show', $this->id);
    }
}

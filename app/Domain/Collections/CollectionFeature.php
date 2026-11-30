<?php

namespace App\Domain\Collections;

use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class CollectionFeature extends Model
{
    use HasUuids;

    public const PENDING = 'pending';

    public const ACCEPTED = 'accepted';

    public const REJECTED = 'rejected';

    public const REVOKED = 'revoked';

    public const REMOVED = 'removed';

    protected $fillable = ['collection_id', 'curator_id', 'target_id', 'request_uri', 'collection_uri', 'collection_name', 'state', 'authorization_uri'];

    public function collection(): BelongsTo
    {
        return $this->belongsTo(Collection::class);
    }

    public function curator(): BelongsTo
    {
        return $this->belongsTo(Actor::class, 'curator_id');
    }

    public function target(): BelongsTo
    {
        return $this->belongsTo(Actor::class, 'target_id');
    }

    public static function allowsInclusion(Actor $actor): bool
    {
        return (bool) ($actor->user?->settings?->discoverable ?? $actor->discoverable);
    }

    public static function canPublishReference(Actor $actor, ?self $feature): bool
    {
        return ! $actor->isLocal() && in_array($feature?->state, [null, self::PENDING, self::REMOVED], true)
            && $actor->endpoints?->declares_feature_policy === false;
    }
}

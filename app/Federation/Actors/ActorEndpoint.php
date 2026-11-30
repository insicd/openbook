<?php

namespace App\Federation\Actors;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Endpoint ActivityPub dichiarati da un Actor (inbox, outbox, followers,
 * following, shared inbox).
 *
 * @property string $id
 * @property string $actor_id
 * @property string|null $inbox
 * @property string|null $featured
 * @property string|null $featured_collections
 * @property string|null $outbox
 * @property string|null $events
 * @property string|null $followers
 * @property string|null $following
 * @property string|null $shared_inbox
 * @property bool|null $declares_feature_policy
 */
class ActorEndpoint extends Model
{
    use HasUuids;

    protected $table = 'actor_endpoints';

    /**
     * @var list<string>
     */
    protected $fillable = [
        'actor_id',
        'inbox',
        'outbox',
        'featured',
        'featured_collections',
        'events',
        'followers',
        'following',
        'shared_inbox',
        'declares_feature_policy',
    ];

    protected $casts = ['declares_feature_policy' => 'boolean'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }
}

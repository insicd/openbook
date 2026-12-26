<?php

namespace App\Domain\Collections;

use App\Application\Services\ActorBlocks;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Expression;

class Collection extends Model
{
    use HasUuids;

    protected $fillable = ['actor_id', 'visibility', 'name', 'description', 'remote_uri'];

    protected $casts = ['refreshed_at' => 'datetime'];

    public function actor(): BelongsTo
    {
        return $this->belongsTo(Actor::class);
    }

    public function posts(): BelongsToMany
    {
        return $this->belongsToMany(Post::class, 'collection_posts', 'collection_id', 'post_id')->withTimestamps();
    }

    public function orderedPosts(): BelongsToMany
    {
        return $this->orderMembers($this->posts());
    }

    public function actors(): BelongsToMany
    {
        return $this->belongsToMany(Actor::class, 'collection_actors')->withTimestamps();
    }

    public function orderedActors(): BelongsToMany
    {
        return $this->orderMembers($this->actors());
    }

    /** @return array{string, 'asc'|'desc'} */
    public function memberOrder(): array
    {
        return $this->remote_uri === null ? ['created_at', 'desc'] : ['position', 'asc'];
    }

    private function orderMembers(BelongsToMany $members): BelongsToMany
    {
        [$column, $direction] = $this->memberOrder();
        if ($column === 'position') {
            $members->withPivot($column);
        }

        return $members->orderByPivot($column, $direction)->orderByPivot($members->getRelatedPivotKeyName(), $direction);
    }

    public function features(): HasMany
    {
        return $this->hasMany(CollectionFeature::class);
    }

    public function scopeOrderedForOwner(Builder $query, Actor $owner): Builder
    {
        return $query->where('actor_id', $owner->id)->orderBy('name')->orderBy('id');
    }

    public function isOwnedBy(?Actor $actor): bool
    {
        return $actor !== null && $this->actor_id === $actor->id;
    }

    public function isEditableBy(Actor $actor): bool
    {
        return $this->remote_uri === null && $actor->isLocal() && $this->isOwnedBy($actor);
    }

    public static function supportsOwner(Actor $actor): bool
    {
        return $actor->isActive() && ! $actor->isRemotelySuspended()
            && (! $actor->isLocal() || ($actor->isPerson() && $actor->user?->isActive() === true));
    }

    public function isAvailable(): bool
    {
        $actor = $this->actor;

        return $actor !== null && self::supportsOwner($actor)
            && ($actor->isLocal() ? $this->remote_uri === null : $this->remote_uri !== null && $this->visibility === 'public');
    }

    public function scopeVisibleTo(Builder $query, ?Actor $viewer): Builder
    {
        ActorBlocks::exclude($query, $viewer?->id, 'collections.actor_id');

        return $query->where(function (Builder $visible) use ($viewer): void {
            $visible->where('visibility', 'public');
            if ($viewer !== null) {
                $visible->orWhere('actor_id', $viewer->id);
            }
        });
    }

    public function scopePublicFederated(Builder $query): Builder
    {
        return $query->visibleTo(null)->whereNull('remote_uri')->where(function (Builder $members): void {
            $members->whereHas('actors')->orWhereHas('posts', fn (Builder $posts) => $posts
                ->availableTo(null)
                ->publiclyCollectableBy(new Expression('collections.actor_id')));
        });
    }

    public function postsFor(?Actor $viewer): BelongsToMany
    {
        $posts = $this->orderedPosts()->availableTo($this->remote_uri === null ? $viewer : null);

        if ($this->remote_uri !== null) {
            ActorBlocks::exclude($posts->getQuery(), $viewer?->id, 'posts.actor_id');
        }

        if (! $this->isOwnedBy($viewer)) {
            $origin = $this->remote_uri === null ? null : parse_url($this->remote_uri, PHP_URL_HOST);
            $posts->publiclyCollectableBy($this->actor_id, is_string($origin) ? $origin : null);
        }

        return $posts;
    }
}

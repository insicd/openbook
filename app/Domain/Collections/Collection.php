<?php

namespace App\Domain\Collections;

use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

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

    public function actors(): BelongsToMany
    {
        return $this->belongsToMany(Actor::class, 'collection_actors')->withTimestamps();
    }

    public function orderedActors(): BelongsToMany
    {
        return $this->remote_uri === null
            ? $this->actors()->orderByPivot('created_at', 'desc')->orderByPivot('actor_id', 'desc')
            : $this->actors()->orderByPivot('position')->orderByPivot('actor_id');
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

    public function scopeVisibleTo(Builder $query, ?Actor $viewer): Builder
    {
        return $query->where(function (Builder $visible) use ($viewer): void {
            $visible->where('visibility', 'public');
            if ($viewer !== null) {
                $visible->orWhere('actor_id', $viewer->id);
            }
        });
    }

    public function scopePublicProfileCollections(Builder $query): Builder
    {
        return $query->visibleTo(null)->whereNull('remote_uri')->whereHas('actors');
    }

    public function postsFor(?Actor $viewer): BelongsToMany
    {
        $posts = $this->posts()->where('posts.status', Post::STATUS_PUBLISHED)
            ->excludingPrivateMessages()->visibleTo($viewer)->with(Post::CARD_RELATIONS);

        if (! $this->isOwnedBy($viewer)) {
            $posts->where('posts.visibility', Post::VISIBILITY_PUBLIC)
                ->whereHas('actor', function (Builder $author): void {
                    $author->where(function (Builder $policy): void {
                        $policy->whereNull('can_collect')
                            ->orWhere('can_collect', 'everyone')
                            ->orWhere(function (Builder $followers): void {
                                $followers->where('can_collect', 'followers')
                                    ->whereIn('actors.id', Follow::query()
                                        ->select('following_id')
                                        ->where('follower_id', $this->actor_id)
                                        ->where('status', Follow::STATUS_ACCEPTED));
                            });
                    });
                });
        }

        return $posts;
    }
}

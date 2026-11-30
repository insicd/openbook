<?php

namespace App\Application\Services;

use App\Application\Queries\CollectionPage;
use App\Application\Queries\CollectionPagination;
use App\Application\Queries\PersonQuery;
use App\Domain\Accounts\User;
use App\Domain\Comments\Comment;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

final class NotificationInbox
{
    public function __construct(
        private readonly CollectionPagination $pagination,
        private readonly PersonQuery $people,
    ) {}

    public function recent(User $recipient): Builder
    {
        return $this->receivedBy($recipient)->with(['actor.user.profile', 'notifiable'])
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    public function page(User $recipient, ?string $after, int $limit): ?CollectionPage
    {
        $post = fn (Builder $query) => $query->availableTo($recipient->actor);
        $person = fn (Builder|BelongsTo $query) => $query->whereIn('actors.id', $this->people->available()->select('actors.id'));
        $query = $this->recent($recipient)->with([
            'actor.community.actor',
            'notifiable' => fn (MorphTo $target) => $target->constrain([
                Post::class => $post,
                Comment::class => fn (Builder $query) => $query->where('status', Comment::STATUS_PUBLISHED)->whereHas('post', $post),
                Actor::class => $person,
            ])->morphWith([Follow::class => ['follower' => $person, 'following' => $person]]),
        ]);
        $page = $this->pagination->recent($query, $after, $limit);
        $page?->items->where('type', Notification::TYPE_COMMUNITY_POST)->loadMorph('notifiable', [
            Post::class => [
                'community.actor',
                'announces' => fn (HasMany $announces) => $announces->with('actor')->whereHas('actor',
                    fn (Builder $actor) => $actor->where('type', Actor::TYPE_GROUP)),
            ],
        ]);

        return $page;
    }

    public function unreadCount(User $recipient): int
    {
        return $this->receivedBy($recipient)->whereNull('read_at')->count();
    }

    public function markRead(User $recipient, ?string $notificationId = null): bool
    {
        return DB::transaction(function () use ($recipient, $notificationId): bool {
            $query = $this->receivedBy($recipient)->when($notificationId !== null, fn (Builder $query) => $query->whereKey($notificationId));
            if ((clone $query)->whereNull('read_at')->update(['read_at' => now()]) > 0) {
                $recipient->bumpNotificationsRevision();

                return true;
            }

            return $notificationId === null || $query->exists();
        });
    }

    private function receivedBy(User $recipient): Builder
    {
        return Notification::query()->where('recipient_id', $recipient->id);
    }
}

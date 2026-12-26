<?php

namespace App\Application\Services;

use App\Application\Queries\CollectionPage;
use App\Application\Queries\CollectionPagination;
use App\Application\Queries\ConversationListQuery;
use App\Application\Queries\PersonQuery;
use App\Domain\Accounts\User;
use App\Domain\Comments\Comment;
use App\Domain\Notifications\Notification;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\DB;

final class NotificationInbox
{
    public function __construct(
        private readonly CollectionPagination $pagination,
        private readonly PersonQuery $people,
        private readonly ConversationListQuery $conversations,
    ) {}

    public function recent(User $recipient): Builder
    {
        return $this->ordered($recipient)->with('notifiable');
    }

    private function ordered(User $recipient): Builder
    {
        return $this->receivedBy($recipient)->with('actor.user.profile')
            ->orderByDesc('created_at')->orderByDesc('id');
    }

    public function page(User $recipient, ?string $after, int $limit): ?CollectionPage
    {
        $query = $this->ordered($recipient)->with('actor.community.actor');
        $page = $this->pagination->recent($query, $after, $limit);
        if ($page === null || $page->items->isEmpty()) {
            return $page;
        }

        [$messages, $others] = $page->items->partition(fn (Notification $item) => $item->isMessage());
        $this->loadMessageTargets($messages, $recipient->actor);
        $this->loadOtherTargets($others, $recipient);

        return $page;
    }

    private function loadMessageTargets(Collection $messages, Actor $viewer): void
    {
        $messages->load([
            'notifiable' => fn (MorphTo $target) => $target->constrain([
                Post::class => fn (Builder $query) => $this->conversations->notificationTargets($query, $viewer),
            ]),
        ]);
        $messages->where('type', Notification::TYPE_CONTENT_SHARED)->loadMorph('notifiable', [
            Post::class => $this->conversations->shareRelations($viewer),
        ]);
    }

    private function loadOtherTargets(Collection $others, User $recipient): void
    {
        $post = fn (Builder $query) => $query->availableTo($recipient->actor);
        $person = fn (Builder|BelongsTo $query) => $query->whereIn('actors.id', $this->people->available()->select('actors.id'));
        $others->load([
            'notifiable' => fn (MorphTo $target) => $target->constrain([
                Post::class => $post,
                Comment::class => fn (Builder $query) => $query->where('status', Comment::STATUS_PUBLISHED)->whereHas('post', $post),
                Actor::class => $person,
            ])->morphWith([Follow::class => ['follower' => $person, 'following' => $person]]),
        ]);
        $others->where('type', Notification::TYPE_COMMUNITY_POST)->loadMorph('notifiable', [
            Post::class => [
                'community.actor',
                'announces' => fn (HasMany $announces) => $announces->with('actor')->whereHas('actor',
                    fn (Builder $actor) => $actor->where('type', Actor::TYPE_GROUP)),
            ],
        ]);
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
        $query = Notification::query()->where('recipient_id', $recipient->id);

        return ActorBlocks::exclude($query, $recipient->actor?->id, 'actor_id', nullable: true);
    }
}

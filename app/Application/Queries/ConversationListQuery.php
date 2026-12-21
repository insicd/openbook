<?php

namespace App\Application\Queries;

use App\Domain\Events\Event;
use App\Domain\Messaging\Conversation;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Elenco conversazioni e messaggi per la UI chat.
 */
final class ConversationListQuery
{
    public function forActor(Actor $viewer, int $perPage = 30): LengthAwarePaginator
    {
        return Conversation::query()
            ->where(function ($query) use ($viewer) {
                $query->where('participant_low_id', $viewer->id)
                    ->orWhere('participant_high_id', $viewer->id);
            })
            ->whereNotNull('last_message_at')
            ->with([
                'participantLow.user.profile',
                'participantHigh.user.profile',
            ])
            ->withCount(['messages'])
            ->orderByDesc('last_message_at')
            ->paginate($perPage);
    }

    /**
     * @return Collection<int, Post>
     */
    public function messagesFor(Conversation $conversation, Actor $viewer, int $limit = 100): Collection
    {
        return $this->messageQuery($conversation)
            ->with($this->messageRelations($viewer))
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get()->reverse()->values();
    }

    public function latestMessagePreview(Conversation $conversation): ?Post
    {
        return $this->messageQuery($conversation)
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Messaggi arrivati dopo un certo cursore (per polling live del thread).
     *
     * @return Collection<int, Post>
     */
    public function messagesAfter(Conversation $conversation, Actor $viewer, ?string $afterMessageId = null, int $limit = 50): Collection
    {
        $query = $this->messageQuery($conversation)
            ->with($this->messageRelations($viewer))
            ->orderBy('created_at')
            ->orderBy('id');

        if ($afterMessageId !== null && $afterMessageId !== '') {
            $cursor = Post::query()
                ->where('conversation_id', $conversation->id)
                ->whereKey($afterMessageId)
                ->first(['id', 'created_at']);

            if ($cursor !== null) {
                $query->afterArrival($cursor->created_at, $cursor->id);
            }
        }

        return $query->limit($limit)->get();
    }

    public function threadRevision(Conversation $conversation): string
    {
        $latest = $this->messageQuery($conversation)
            ->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'created_at']);

        if ($latest === null) {
            return 'empty';
        }

        return $latest->id.'@'.$latest->created_at->timestamp;
    }

    /** @return array<int|string, string|\Closure> */
    public function messageRelations(Actor $viewer): array
    {
        return [
            'actor.user.profile',
            ...$this->shareRelations($viewer),
            'quotedPost.actor.user.profile', 'quotedPost.community.actor', 'quotedPost.media.thumbnail', 'quotedPost.hashtags',
            'quotedActor.user.profile',
            'quotedEvent.actor.user.profile', 'quotedEvent.location', 'quotedEvent.media.thumbnail',
        ];
    }

    /** @return array<int|string, string|\Closure> */
    public function shareRelations(Actor $viewer): array
    {
        return [
            'quotedHashtag',
            'quotedPost' => fn ($query) => $query->availableTo($viewer),
            'quotedActor' => fn ($query) => $query->where('type', Actor::TYPE_PERSON)
                ->where('status', Actor::STATUS_ACTIVE)->where('remote_suspended', false),
            'quotedEvent' => fn ($query) => $query->where('status', '!=', Event::STATUS_DELETED)->visibleTo($viewer),
        ];
    }

    private function messageQuery(Conversation $conversation): Builder
    {
        return $conversation->messages()->getQuery()->reorder();
    }
}

<?php

namespace App\Application\Queries;

use App\Domain\Events\Event;
use App\Domain\Messaging\Conversation;
use App\Domain\Posts\Post;
use App\Federation\Actors\Actor;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Conversazioni, messaggi e riferimenti visibili al partecipante.
 */
final class ConversationListQuery
{
    public const PARTICIPANT_RELATIONS = ['participantLow.user.profile', 'participantHigh.user.profile'];

    public function __construct(private readonly CollectionPagination $pagination) {}

    public function page(Actor $viewer, ?string $after, int $limit): ?CollectionPage
    {
        $query = $this->activeConversations($viewer)->orderByDesc('id');

        return $this->pagination->conversations($query, $after, $limit);
    }

    /** @return Collection<string, Post> Latest available messages keyed by conversation ID. */
    public function previews(Actor $viewer, array $conversationIds): Collection
    {
        if ($conversationIds === []) {
            return collect();
        }

        // The leading column lets MySQL scan the arrival index backwards without sorting each thread.
        $latest = $this->publishedMessages()->select('id')->whereColumn('conversation_id', 'conversations.id')
            ->orderByDesc('conversation_id')->orderByDesc('created_at')->orderByDesc('id')->limit(1);

        $ids = $this->participantConversations($viewer)->whereKey($conversationIds)
            ->selectSub($latest, 'message_id')->pluck('message_id')->filter();

        if ($ids->isEmpty()) {
            return collect();
        }

        return $this->publishedMessages()->whereKey($ids->all())->whereIn('conversation_id', $conversationIds)
            ->with($this->shareRelations($viewer))->get()->keyBy('conversation_id');
    }

    private function publishedMessages(): Builder
    {
        return Post::query()->where('visibility', Post::VISIBILITY_DIRECT)->where('status', Post::STATUS_PUBLISHED);
    }

    public function history(Conversation $conversation, Actor $viewer, ?string $before, ?string $after, int $limit): ?CollectionPage
    {
        $query = $this->messageQuery($conversation)->with($this->messageReferences($viewer));

        return $this->pagination->history($query, $before, $after, $limit);
    }

    public function findForActor(Actor $viewer, string $id): ?Conversation
    {
        return Str::isUuid($id) ? $this->participantConversations($viewer)->find($id) : null;
    }

    public function forActor(Actor $viewer, int $perPage = 30): LengthAwarePaginator
    {
        return $this->activeConversations($viewer)
            ->with(self::PARTICIPANT_RELATIONS)
            ->withCount(['messages'])
            ->paginate($perPage);
    }

    private function activeConversations(Actor $viewer): Builder
    {
        return $this->participantConversations($viewer)
            ->whereNotNull('last_message_at')->orderByDesc('last_message_at');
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

    public function receivedMessage(Conversation $conversation, Actor $viewer, string $messageId): ?Post
    {
        return $this->messageQuery($conversation)->where('actor_id', '!=', $viewer->id)->find($messageId);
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
            ...$this->messageReferences($viewer),
            'quotedPost.actor.user.profile', 'quotedPost.community.actor', 'quotedPost.media.thumbnail', 'quotedPost.hashtags',
            'quotedActor.user.profile',
            'quotedEvent.actor.user.profile', 'quotedEvent.location', 'quotedEvent.media.thumbnail',
        ];
    }

    /** @return array<int|string, string|\Closure> */
    private function messageReferences(Actor $viewer): array
    {
        return ['actor.user.profile', ...$this->shareRelations($viewer)];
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

    public function notificationTargets(Builder $messages, Actor $viewer): Builder
    {
        return $messages->select(['id', 'conversation_id', 'visibility',
            'quoted_post_id', 'quoted_actor_id', 'quoted_event_id', 'quoted_hashtag_id'])
            ->where('visibility', Post::VISIBILITY_DIRECT)
            ->where('status', Post::STATUS_PUBLISHED)
            ->whereIn('conversation_id', $this->participantConversations($viewer)->select('id'));
    }

    private function participantConversations(Actor $viewer): Builder
    {
        return Conversation::query()->where(function (Builder $query) use ($viewer) {
            $query->where('participant_low_id', $viewer->id)
                ->orWhere('participant_high_id', $viewer->id);
        });
    }

    private function messageQuery(Conversation $conversation): Builder
    {
        return $conversation->messages()->getQuery()->reorder();
    }
}

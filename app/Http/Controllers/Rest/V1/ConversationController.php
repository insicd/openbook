<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\ConversationListQuery;
use App\Application\Services\ContentCreationGuard;
use App\Application\Services\ConversationReadTracker;
use App\Application\Services\DirectMessagePolicy;
use App\Domain\Messaging\Conversation;
use App\Http\Controllers\Concerns\PaginatesRestCollections;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\ConversationResource;
use App\Http\Resources\Rest\V1\MessageResource;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ConversationController extends Controller
{
    use PaginatesRestCollections;

    public function __construct(
        private readonly ConversationListQuery $conversations,
        private readonly ConversationReadTracker $reads,
        private readonly DirectMessagePolicy $policy,
    ) {}

    public function index(Request $request): Response
    {
        $parameters = $this->pageParameters($request, ['before' => ['prohibited']]);
        $limit = $parameters['limit'];
        $page = $this->conversations->page($request->user()->actor, $parameters['after'] ?? null, $limit);
        $resources = $page === null ? [] : $this->resources($request, $page->items);

        return $this->pageResponse($request, $page, ['limit' => $limit],
            fn (Conversation $chat) => $resources[$chat->id]->resolve($request));
    }

    public function show(Request $request, string $conversationId): Response
    {
        $conversation = $this->conversations->findForActor($request->user()->actor, $conversationId) ?? abort(404);

        return $this->conditionalResponse($request, $this->detail($request, $conversation));
    }

    public function update(Request $request, string $conversationId): Response
    {
        $viewer = $request->user()->actor;
        $conversation = $this->conversations->findForActor($viewer, $conversationId) ?? abort(404);
        $data = $this->validatedJson($request, ['conversationLastReadMessageId' => ['required', 'uuid']]);
        $message = $this->conversations->receivedMessage($conversation, $viewer, $data['conversationLastReadMessageId']);
        if ($message === null) {
            $this->invalid(['conversationLastReadMessageId' => ['Select an incoming message in this conversation.']]);
        }

        $this->reads->markRead($conversation, $viewer, $message);

        return $this->detail($request, $conversation)->header('Cache-Control', 'no-store');
    }

    private function detail(Request $request, Conversation $conversation): Response
    {
        return $this->resources($request, new Collection([$conversation]))[$conversation->id]->toResponse($request);
    }

    /** @return array<string, ConversationResource> */
    private function resources(Request $request, Collection $chats): array
    {
        if ($chats->isEmpty()) {
            return [];
        }

        $viewer = $request->user()->actor;
        $ids = $chats->modelKeys();
        $chats->load(ConversationListQuery::PARTICIPANT_RELATIONS);
        $previews = $this->conversations->previews($viewer, $ids);
        $positions = $this->reads->lastReadMessageIds($viewer, $ids);
        $unread = $this->reads->unreadFlags($viewer, $ids);
        $permissions = ContentCreationGuard::allows($request->user())
            ? $this->policy->permissions($viewer, $chats->map(fn (Conversation $chat) => $chat->otherParticipant($viewer)))
            : [];

        $resources = [];
        foreach ($chats as $chat) {
            $last = $previews->get($chat->id);
            $last?->setRelation('actor', $last->actor_id === $chat->participant_low_id ? $chat->participantLow : $chat->participantHigh);
            $resources[$chat->id] = new ConversationResource(
                $chat,
                $last === null ? null : new MessageResource($last),
                $positions[$chat->id] ?? null,
                $unread[$chat->id] ?? false,
                $permissions[$chat->otherParticipant($viewer)->id] ?? false,
            );
        }

        return $resources;
    }
}

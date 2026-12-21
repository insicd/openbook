<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\ConversationListQuery;
use App\Application\Services\ContentCreationGuard;
use App\Application\Services\ConversationReadTracker;
use App\Application\Services\DirectMessagePolicy;
use App\Domain\Messaging\Conversation;
use App\Http\Controllers\Concerns\RespondsWithConditionalRest;
use App\Http\Controllers\Concerns\ValidatesRestInput;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\ConversationResource;
use App\Http\Resources\Rest\V1\MessageResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class ConversationController extends Controller
{
    use RespondsWithConditionalRest;
    use ValidatesRestInput;

    public function __construct(
        private readonly ConversationListQuery $conversations,
        private readonly ConversationReadTracker $reads,
        private readonly DirectMessagePolicy $policy,
    ) {}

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
        $viewer = $request->user()->actor;
        $conversation->load(ConversationListQuery::PARTICIPANT_RELATIONS);
        $last = $this->conversations->latestMessagePreview($conversation);
        $other = $conversation->otherParticipant($viewer);
        if ($last !== null) {
            $author = $last->actor_id === $conversation->participant_low_id
                ? $conversation->participantLow : $conversation->participantHigh;
            $last->setRelation('actor', $author)->load($this->conversations->shareRelations($viewer));
        }

        return (new ConversationResource(
            $conversation,
            $last === null ? null : new MessageResource($last),
            $this->reads->lastReadMessageId($conversation, $viewer),
            $this->reads->isUnread($conversation, $viewer),
            ContentCreationGuard::allows($request->user()) && $this->policy->canSend($viewer, $other),
        ))->toResponse($request);
    }
}

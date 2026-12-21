<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\ConversationListQuery;
use App\Application\Queries\PersonQuery;
use App\Application\Services\MessageComposer;
use App\Domain\Messaging\Conversation;
use App\Domain\Posts\Hashtag;
use App\Exceptions\MessageSendingDenied;
use App\Federation\Actors\Actor;
use App\Http\Controllers\Concerns\PaginatesRestCollections;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\MessageResource;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpFoundation\Response;

final class MessageController extends Controller
{
    use PaginatesRestCollections;

    public function __construct(
        private readonly MessageComposer $composer,
        private readonly ConversationListQuery $conversations,
    ) {}

    public function index(Request $request, string $conversationId): Response
    {
        $viewer = $request->user()->actor;
        $conversation = $this->conversations->findForActor($viewer, $conversationId) ?? abort(404);
        $parameters = $this->pageParameters($request, [
            'before' => ['sometimes', 'required', 'uuid', 'missing_with:after'],
        ]);
        $before = $parameters['before'] ?? null;
        $limit = $parameters['limit'];
        $page = $this->conversations->history($conversation, $viewer, $before, $parameters['after'] ?? null, $limit);

        return $this->pageResponse($request, $page, ['limit' => $limit],
            fn ($message) => (new MessageResource($message))->resolve($request),
            cursor: $before === null ? 'after' : 'before');
    }

    public function toPerson(Request $request, string $personId, PersonQuery $people): Response
    {
        abort_unless(Str::isUuid($personId), 404);
        $recipient = $people->findActor($personId);
        abort_if($recipient === null, 404);

        return $this->send($request, $recipient);
    }

    public function toConversation(Request $request, string $conversationId): Response
    {
        $viewer = $request->user()->actor;
        $conversation = $this->conversations->findForActor($viewer, $conversationId) ?? abort(404);

        return $this->send($request, $conversation->otherParticipant($viewer), $conversation);
    }

    private function send(Request $request, Actor $recipient, ?Conversation $conversation = null): Response
    {
        $values = $this->validatedJson($request, [
            'messageContent' => ['required_without:messageShare', 'string', 'max:'.MessageComposer::MAX_LENGTH],
            'messageShare' => ['sometimes', 'required'],
        ], raw: true);
        $body = $values['messageContent'] ?? '';
        $share = isset($values['messageShare']) ? $this->shareIds($values['messageShare']) : [];
        $sender = $request->user()->actor;

        try {
            $message = $this->composer->send($sender, $recipient, $body, $conversation, $share);
        } catch (MessageSendingDenied) {
            abort(403);
        } catch (ValidationException $error) {
            if (isset($error->errors()['body'])) {
                $this->invalid(['messageContent' => ['Provide text or a share.']]);
            }
            $this->invalid(['messageShare' => ['The shared item is unavailable.']]);
        }

        if ($share !== []) {
            $message->load($this->conversations->shareRelations($sender));
        }
        $message->setRelation('actor', $sender);

        return response()->json((new MessageResource($message))->resolve($request), 201, ['Cache-Control' => 'no-store']);
    }

    /** @return array<string, string> */
    private function shareIds(mixed $share): array
    {
        if (! $share instanceof stdClass || count((array) $share) !== 2) {
            $this->invalid(['messageShare' => ['Supply one share type and its identifier.']]);
        }

        [$field, $id] = match ($share->shareType ?? null) {
            'post' => ['quoted_post_id', $share->postId ?? null],
            'person' => ['quoted_actor_id', $share->personId ?? null],
            'event' => ['quoted_event_id', $share->eventId ?? null],
            'hashtag' => ['hashtag_name', $share->hashtagName ?? null],
            default => $this->invalid(['messageShare' => ['Unsupported share type.']]),
        };
        $valid = is_string($id) && match ($field) {
            'hashtag_name' => Hashtag::isValidName($id) && Hashtag::normalize($id) === $id,
            default => Str::isUuid($id),
        };
        if (! $valid) {
            $this->invalid(['messageShare' => ['Invalid share identifier.']]);
        }

        return [$field => $id];
    }
}

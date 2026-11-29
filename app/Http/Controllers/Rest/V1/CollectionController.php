<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\CollectionPage;
use App\Application\Queries\CollectionPagination;
use App\Application\Queries\PersonQuery;
use App\Application\Services\CollectionManager;
use App\Domain\Collections\Collection;
use App\Domain\Posts\Post;
use App\Domain\SocialGraph\Follow;
use App\Federation\Actors\Actor;
use App\Federation\Collections\RemoteProfileCollections;
use App\Http\Controllers\Concerns\RespondsWithConditionalRest;
use App\Http\Controllers\Concerns\ValidatesRestInput;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collections\CollectionRules;
use App\Http\Resources\Rest\V1\CollectionResource;
use App\Http\Resources\Rest\V1\PersonReferenceResource;
use App\Http\Resources\Rest\V1\PostResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class CollectionController extends Controller
{
    use RespondsWithConditionalRest;
    use ValidatesRestInput;

    private const ITEM_RULES = [
        'postId' => ['sometimes', 'required', 'uuid', 'prohibits:personId'],
        'personId' => ['sometimes', 'required', 'uuid'],
    ];

    public function __construct(
        private readonly CollectionManager $collections,
        private readonly RemoteProfileCollections $remote,
        private readonly PersonQuery $people,
        private readonly CollectionPagination $pagination,
    ) {}

    public function index(Request $request, string $personId): Response
    {
        $parameters = $this->pageParameters($request);
        abort_unless(Str::isUuid($personId), 404);
        $owner = $this->people->findActor($personId);
        abort_unless($owner !== null && Collection::supportsOwner($owner), 404);
        if (! $owner->isLocal()) {
            $this->remote->refreshIndex($owner);
            $owner = $this->people->findActor($personId);
            abort_unless($owner !== null && Collection::supportsOwner($owner), 404);
        }

        $query = Collection::query()->orderedForOwner($owner)->visibleTo($request->user()->actor);
        $page = $this->pagination->collections($query, $parameters['after'] ?? null, $parameters['limit']);

        return $this->collectionPage($request, $page, $parameters, $owner);
    }

    public function mine(Request $request): Response
    {
        $parameters = $this->pageParameters($request, self::ITEM_RULES);
        $owner = $request->user()->actor;
        $item = $this->item($parameters['postId'] ?? null, $parameters['personId'] ?? null);
        $query = $item === null ? Collection::query()->orderedForOwner($owner) : $this->collections->pickerQuery($owner, $item);
        $page = $this->pagination->collections($query, $parameters['after'] ?? null, $parameters['limit']);

        return $this->collectionPage($request, $page, $parameters, $owner);
    }

    public function show(Request $request, string $collectionId): Response
    {
        $collection = $this->visibleCollection($request, $collectionId);

        return $this->conditionalResponse($request, (new CollectionResource($collection))->toResponse($request));
    }

    public function posts(Request $request, string $collectionId): Response
    {
        $parameters = $this->pageParameters($request);
        $collection = $this->visibleCollection($request, $collectionId);
        $viewer = $request->user()->actor;
        $query = $collection->postsFor($viewer)->with(PostResource::RELATIONS);
        $page = $this->pagination->members($collection, $query, $parameters['after'] ?? null, $parameters['limit']);
        if ($page !== null) {
            Post::annotateViewerState($page->items, $viewer);
        }

        return $this->pageResponse($request, $page, $parameters, fn (Post $post): array => (new PostResource($post))->resolve($request));
    }

    public function persons(Request $request, string $collectionId): Response
    {
        $parameters = $this->pageParameters($request);
        $collection = $this->visibleCollection($request, $collectionId);
        $page = $this->collections->actorsPage($collection, $request->user()->actor,
            $parameters['after'] ?? null, $parameters['limit']);

        return $this->pageResponse($request, $page, $parameters, function (Actor $actor) use ($request): array {
            $status = $actor->followerRelations->first()?->status;

            return (new PersonReferenceResource($actor))->resolve($request) + [
                'followStatus' => in_array($status, [Follow::STATUS_ACCEPTED, Follow::STATUS_PENDING], true) ? $status : 'none',
            ];
        });
    }

    public function store(Request $request): Response
    {
        $values = $this->validatedJson($request, [
            ...CollectionRules::create('collectionName', 'collectionVisibility'),
            ...self::ITEM_RULES,
        ]);
        $owner = $request->user()->actor;
        $collection = $this->collections->create($owner, [
            'name' => $values['collectionName'],
            'visibility' => $values['collectionVisibility'],
        ], $this->item($values['postId'] ?? null, $values['personId'] ?? null));
        $collection->setRelation('actor', $owner);

        return (new CollectionResource($collection))->toResponse($request)
            ->setStatusCode(201)
            ->header('Location', route('rest.v1.collections.show', $collection))
            ->header('Cache-Control', 'no-store');
    }

    public function update(Request $request, string $collectionId): Response
    {
        $collection = $this->editableCollection($request, $collectionId);
        $values = $this->validatedJson($request, CollectionRules::update('collectionDescription', 'collectionVisibility'));
        if ($values === []) {
            $this->invalid(['body' => ['Provide a description or visibility to update.']]);
        }
        $attributes = [];
        foreach (['collectionVisibility' => 'visibility', 'collectionDescription' => 'description'] as $field => $attribute) {
            if (array_key_exists($field, $values)) {
                $attributes[$attribute] = $values[$field];
            }
        }
        $this->collections->update($request->user()->actor, $collection, $attributes);
        $collection->refresh();

        return (new CollectionResource($collection))->toResponse($request)->header('Cache-Control', 'no-store');
    }

    public function save(Request $request, string $collectionId): Response
    {
        $collection = $this->editableCollection($request, $collectionId);
        $item = $this->item($request->route('postId'), $request->route('personId'));
        $this->collections->save($request->user()->actor, $collection, $item);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function remove(Request $request, string $collectionId): Response
    {
        $collection = $this->editableCollection($request, $collectionId);
        $item = $this->item($request->route('postId'), $request->route('personId'));
        $this->collections->remove($request->user()->actor, $collection, $item);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    private function editableCollection(Request $request, string $collectionId): Collection
    {
        $collection = $this->findVisible($request, $collectionId);
        abort_unless($collection->isEditableBy($request->user()->actor), 403);

        return $collection;
    }

    private function visibleCollection(Request $request, string $collectionId): Collection
    {
        $collection = $this->findVisible($request, $collectionId);
        if ($collection->remote_uri !== null) {
            $collection = $this->remote->refreshDetail($collection);
            abort_if($collection === null, 404);
        }

        return $collection;
    }

    private function findVisible(Request $request, string $collectionId): Collection
    {
        abort_unless(Str::isUuid($collectionId), 404);
        $collection = Collection::query()->visibleTo($request->user()->actor)
            ->with(['actor.user.profile', 'actor.community'])->findOrFail($collectionId);
        abort_unless($collection->isAvailable(), 404);

        return $collection;
    }

    private function item(?string $postId, ?string $personId): Post|Actor|null
    {
        if ($postId !== null) {
            abort_unless(Str::isUuid($postId), 404);

            return Post::query()->findOrFail($postId);
        }
        if ($personId !== null) {
            abort_unless(Str::isUuid($personId), 404);

            return Actor::query()->with(['user', 'community'])->findOrFail($personId);
        }

        return null;
    }

    private function pageParameters(Request $request, array $rules = []): array
    {
        $validator = Validator::make($request->query(), [
            'after' => ['sometimes', 'required', 'uuid'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'page' => ['prohibited'],
            'cursor' => ['prohibited'],
            'afterAt' => ['prohibited'],
            ...$rules,
        ]);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->toArray());
        }
        $values = $validator->validated();
        $values['limit'] = (int) ($values['limit'] ?? 20);

        return $values;
    }

    private function collectionPage(Request $request, ?CollectionPage $page, array $parameters, Actor $owner): Response
    {
        return $this->pageResponse($request, $page, $parameters, function (Collection $collection) use ($request, $owner): array {
            $collection->setRelation('actor', $owner);

            return (new CollectionResource($collection))->resolve($request);
        });
    }

    private function pageResponse(Request $request, ?CollectionPage $page, array $parameters, callable $serialize): Response
    {
        if ($page === null) {
            $this->invalid(['after' => ['The reference item is unavailable in this list.']]);
        }

        $response = response()->json($page->items->map($serialize));
        $next = $page->nextUrl($request->url(), $parameters);
        if ($next !== null) {
            $response->headers->set('Link', '<'.$next.'>; rel="next"');
        }

        return $this->conditionalResponse($request, $response);
    }
}

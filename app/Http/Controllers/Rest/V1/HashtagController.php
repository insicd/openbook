<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\HashtagQuery;
use App\Application\Queries\PopularHashtagsQuery;
use App\Application\Services\HashtagFollowService;
use App\Domain\Posts\Hashtag;
use App\Http\Controllers\Concerns\PaginatesRestCollections;
use App\Http\Controllers\Concerns\ValidatesHashtag;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\HashtagResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class HashtagController extends Controller
{
    use PaginatesRestCollections, ValidatesHashtag;

    public function show(Request $request, string $tag, HashtagFollowService $follows): Response
    {
        $hashtag = Hashtag::query()->where('name', $this->hashtagName($tag))->firstOrFail();
        $hashtag->viewer_follows = $follows->isFollowing($request->user()->actor, $hashtag->name);

        return $this->conditionalResponse($request, (new HashtagResource($hashtag))->toResponse($request));
    }

    public function mine(Request $request, HashtagQuery $hashtags): Response
    {
        $parameters = $this->pageParameters($request, [
            'after' => ['sometimes', 'required', 'string', 'lowercase'],
            'sort' => ['sometimes', 'in:hashtagName'],
            'direction' => ['sometimes', 'in:asc'],
        ]);
        if (isset($parameters['after']) && ! Hashtag::isValidName($parameters['after'])) {
            $this->invalid(['after' => ['Use the canonical hashtag name.']]);
        }
        $page = $hashtags->followed($request->user()->actor, $parameters['after'] ?? null, $parameters['limit']);

        return $this->pageResponse($request, $page, $parameters, function (Hashtag $tag) use ($request) {
            $tag->viewer_follows = true;

            return (new HashtagResource($tag))->resolve($request);
        });
    }

    public function trending(Request $request, PopularHashtagsQuery $popular, HashtagQuery $hashtags): Response
    {
        $tags = $popular->top(PopularHashtagsQuery::PAGE_LIMIT);
        $hashtags->annotateFollowState($tags, $request->user()->actor);

        return $this->conditionalResponse($request, response()->json(HashtagResource::collection($tags)->resolve($request)));
    }
}

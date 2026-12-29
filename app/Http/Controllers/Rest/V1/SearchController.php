<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\CollectionPage;
use App\Application\Queries\HashtagQuery;
use App\Application\Queries\LocalSearchQuery;
use App\Application\Queries\PeopleSearchQuery;
use App\Domain\Posts\Hashtag;
use App\Http\Controllers\Concerns\PaginatesRestCollections;
use App\Http\Controllers\Concerns\ValidatesHashtag;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\HashtagResource;
use App\Http\Resources\Rest\V1\PersonReferenceResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class SearchController extends Controller
{
    use PaginatesRestCollections, ValidatesHashtag;

    private const MAX_PREVIEW_SIZE = 25;

    public function __invoke(Request $request, PeopleSearchQuery $peopleSearch, LocalSearchQuery $local, HashtagQuery $hashtags): Response
    {
        $minLength = (int) config('openbook.search.min_length', 2);
        $rules = [
            'q' => ['required', 'string', 'min:'.$minLength],
            'type' => ['sometimes', 'string', 'in:profile,hashtag'],
        ];
        if (! $request->query->has('type')) {
            $rules['limit'] = $rules['after'] = ['missing'];
        } elseif ($request->query('type') === 'hashtag') {
            $rules['after'] = $this->hashtagCursorRules();
        }
        $parameters = $this->pageParameters($request, $rules);
        $query = $parameters['q'];
        $type = $parameters['type'] ?? null;
        $after = $parameters['after'] ?? null;
        $limit = $type === null
            ? min(self::MAX_PREVIEW_SIZE, max(1, (int) config('openbook.search.per_section', 10)))
            : $parameters['limit'];

        $results = [];
        if ($type === null || $type === 'profile') {
            $profiles = $peopleSearch->search($query, $limit + 1, $minLength, $after);
            if ($profiles === null) {
                $this->invalid(['after' => ['The reference profile is unavailable in this search.']]);
            }
            $page = new CollectionPage($profiles, $limit);
            $results['profiles'] = PersonReferenceResource::collection($page->items)->resolve($request);
            $results['hasMore']['profiles'] = $page->hasMore();
        }
        if ($type === null || $type === 'hashtag') {
            $tags = $local->hashtags(Hashtag::normalize($query), $limit + 1, $after);
            if ($tags === null) {
                $this->invalid(['after' => ['The reference hashtag is unavailable in this search.']]);
            }
            $page = new CollectionPage($tags, $limit, 'name');
            $hashtags->annotateFollowState($page->items, $request->user()->actor);
            $results['hashtags'] = HashtagResource::collection($page->items)->resolve($request);
            $results['hasMore']['hashtags'] = $page->hasMore();
        }

        $response = response()->json($results);

        return $type === null
            ? $this->conditionalResponse($request, $response)
            : $this->withNextLink($request, $response, $page, $parameters);
    }
}

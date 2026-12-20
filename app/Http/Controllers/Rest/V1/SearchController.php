<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\HashtagQuery;
use App\Application\Queries\LocalSearchQuery;
use App\Application\Queries\PeopleSearchQuery;
use App\Domain\Posts\Hashtag;
use App\Http\Controllers\Concerns\RespondsWithConditionalRest;
use App\Http\Controllers\Concerns\ValidatesRestInput;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\HashtagResource;
use App\Http\Resources\Rest\V1\PersonReferenceResource;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

final class SearchController extends Controller
{
    use RespondsWithConditionalRest;
    use ValidatesRestInput;

    public function __invoke(Request $request, PeopleSearchQuery $peopleSearch, LocalSearchQuery $local, HashtagQuery $hashtags): Response
    {
        $minLength = (int) config('openbook.search.min_length', 2);
        $validator = Validator::make($request->query(), [
            'q' => ['required', 'string', 'min:'.$minLength],
            'type' => ['sometimes', 'string', Rule::in(['profile', 'hashtag'])],
        ]);
        if ($validator->fails()) {
            $this->invalid($validator->errors()->toArray());
        }

        $query = $validator->validated()['q'];
        $type = $validator->validated()['type'] ?? null;
        $limit = (int) config('openbook.search.per_section', 10);
        $results = [];
        if ($type === null || $type === 'profile') {
            $profiles = $peopleSearch->search($query, $limit, $minLength);
            $results['profiles'] = PersonReferenceResource::collection($profiles)->resolve($request);
        }
        if ($type === null || $type === 'hashtag') {
            $tags = $local->hashtags(Hashtag::normalize($query), $limit);
            $hashtags->annotateFollowState($tags, $request->user()->actor);
            $results['hashtags'] = HashtagResource::collection($tags)->resolve($request);
        }

        return $this->conditionalResponse($request, response()->json($results));
    }
}

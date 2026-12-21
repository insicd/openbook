<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Services\HashtagFollowService;
use App\Http\Controllers\Concerns\RespondsWithConditionalRest;
use App\Http\Controllers\Concerns\ValidatesHashtag;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\FollowResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class HashtagFollowController extends Controller
{
    use RespondsWithConditionalRest, ValidatesHashtag;

    public function show(Request $request, string $tag, HashtagFollowService $follows): Response
    {
        $following = $follows->isFollowing($request->user()->actor, $this->hashtagName($tag));
        $resource = new FollowResource($following ? 'accepted' : 'none');

        return $this->conditionalResponse($request, $resource->toResponse($request));
    }

    public function store(Request $request, string $tag, HashtagFollowService $follows): Response
    {
        $name = $this->hashtagName($tag);
        $created = $follows->follow($request->user()->actor, $name);
        $response = (new FollowResource('accepted'))->toResponse($request);
        if ($created) {
            $response->setStatusCode(201);
            $response->headers->set('Location', route('rest.v1.hashtags.follow.show', ['tag' => $name]));
        }
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    public function destroy(Request $request, string $tag, HashtagFollowService $follows): Response
    {
        $follows->unfollow($request->user()->actor, $this->hashtagName($tag));

        return response()->noContent()->header('Cache-Control', 'no-store');
    }
}

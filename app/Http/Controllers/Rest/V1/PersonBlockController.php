<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Queries\CollectionPage;
use App\Application\Services\ActorBlockManager;
use App\Application\Services\ActorBlocks;
use App\Federation\Actors\Actor;
use App\Http\Controllers\Concerns\PaginatesRestCollections;
use App\Http\Controllers\Controller;
use App\Http\Resources\Rest\V1\PersonReferenceResource;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PersonBlockController extends Controller
{
    use PaginatesRestCollections;

    public function index(Request $request, ActorBlocks $blocks): Response
    {
        $params = $this->pageParameters($request);
        $query = $blocks->outgoing($request->user()->actor);
        if (isset($params['after'])) {
            if (! (clone $query)->whereKey($params['after'])->exists()) {
                $this->invalid(['after' => ['The reference person is not in this list.']]);
            }
            $query->where('actors.id', '>', $params['after']);
        }
        $page = new CollectionPage($query->limit($params['limit'] + 1)->get(), $params['limit']);

        return $this->pageResponse($request, $page, $params, fn (Actor $actor) => (new PersonReferenceResource($actor))->resolve($request));
    }

    public function relationship(Request $request, string $personId, ActorBlockManager $manager, ActorBlocks $blocks): Response
    {
        $actor = Actor::find($personId);
        abort_if($actor === null, 404);
        $viewer = $request->user()->actor;
        abort_unless($actor->supportsPersonalBlocks() && (! $actor->isDeleted() || $blocks->state($viewer, $actor)['blocking']), 404);
        abort_if($viewer->is($actor), 422);
        if ($request->isMethod('PUT') || $request->isMethod('DELETE')) {
            $manager->set($viewer, $actor, $request->isMethod('PUT'));
        }

        return response()->json($blocks->state($viewer, $actor))->header('Cache-Control', 'private, no-store');
    }
}

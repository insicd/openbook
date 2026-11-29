<?php

namespace App\Http\Controllers\Federation;

use App\Domain\Collections\Collection;
use App\Domain\Collections\CollectionFeature;
use App\Federation\Actors\LocalActorResolver;
use App\Federation\Collections\CollectionFeatureFederation;
use App\Federation\Serialization\CollectionFeatureSerializer;
use App\Federation\Serialization\CollectionSerializer;
use App\Federation\Serialization\ProfileCollectionSerializer;
use App\Http\Controllers\Controller;
use App\Http\Support\ActivityPubNegotiation;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

final class ProfileCollectionsController extends Controller
{
    public function authorization(string $feature, CollectionFeatureFederation $federation): JsonResponse
    {
        $grant = CollectionFeature::query()->where('authorization_uri', route('feature-authorizations.show', $feature))->firstOrFail();
        abort_unless($federation->canServeAuthorization($grant), 404);

        return ActivityPubNegotiation::response(CollectionFeatureSerializer::authorization($grant))
            ->header('Cache-Control', 'no-store');
    }

    public function index(Request $request, string $username, LocalActorResolver $localActors): JsonResponse
    {
        $actor = $localActors->findByUsernameOrFail($username);
        abort_unless(ProfileCollectionSerializer::supportsOwner($actor), 404);

        $id = route('profile-collections.index', $actor->preferred_username);
        $collections = Collection::query()->orderedForOwner($actor)->publicProfileCollections();
        if (! $request->has('page')) {
            return ActivityPubNegotiation::response(CollectionSerializer::collection($id, $collections->count(), $id.'?page=1'));
        }

        $page = max(1, $request->integer('page'));
        $items = $collections->simplePaginate((int) config('openbook.feed.per_page', 20), page: $page);

        return ActivityPubNegotiation::response(CollectionSerializer::page(
            $id.'?page='.$page,
            $id,
            $items->getCollection()->map(fn (Collection $collection): string => route('collections.show', $collection))->all(),
            $items->hasMorePages() ? $id.'?page='.($page + 1) : null,
            $page > 1 ? $id.'?page='.($page - 1) : null,
        ));
    }
}

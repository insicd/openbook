<?php

namespace App\Http\Resources\Rest\V1;

use App\Domain\Collections\Collection;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class CollectionResource extends JsonResource
{
    public static $wrap = null;

    public function toArray(Request $request): array
    {
        /** @var Collection $collection */
        $collection = $this->resource;

        return [
            'collectionId' => $collection->id,
            'collectionName' => $collection->name,
            'collectionDescription' => $collection->description,
            'collectionVisibility' => $collection->visibility,
            'collectionOwner' => (new PersonReferenceResource($collection->actor))->resolve($request),
            'collectionContainsItem' => $this->whenHas('contains_item'),
        ];
    }
}

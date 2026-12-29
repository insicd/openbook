<?php

namespace App\Http\Controllers\Concerns;

use App\Application\Queries\CollectionPage;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Symfony\Component\HttpFoundation\Response;

trait PaginatesRestCollections
{
    use RespondsWithConditionalRest;
    use ValidatesRestInput;

    protected function pageParameters(Request $request, array $rules = []): array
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

    protected function pageResponse(Request $request, ?CollectionPage $page, array $parameters, callable $serialize, string $cursor = 'after'): Response
    {
        if ($page === null) {
            $this->invalid([$cursor => ['The reference item is unavailable in this list.']]);
        }

        return $this->withNextLink($request, response()->json($page->items->map($serialize)), $page, $parameters);
    }

    protected function withNextLink(Request $request, Response $response, CollectionPage $page, array $parameters): Response
    {
        $next = $page->nextUrl($request->url(), $parameters);
        if ($next !== null) {
            $response->headers->set('Link', '<'.$next.'>; rel="next"');
        }

        return $this->conditionalResponse($request, $response);
    }
}

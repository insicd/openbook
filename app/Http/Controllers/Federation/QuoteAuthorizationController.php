<?php

namespace App\Http\Controllers\Federation;

use App\Federation\Quotes\QuoteAuthorization;
use App\Federation\Serialization\QuoteSerializer;
use App\Http\Controllers\Controller;
use App\Http\Support\ActivityPubNegotiation;
use Illuminate\Http\JsonResponse;

final class QuoteAuthorizationController extends Controller
{
    public function __invoke(string $authorization): JsonResponse
    {
        $authorization = QuoteAuthorization::query()->findOrFail($authorization);
        abort_unless($authorization->isValid(), 404);

        return ActivityPubNegotiation::response(QuoteSerializer::authorization($authorization))
            ->header('Cache-Control', 'no-store');
    }
}

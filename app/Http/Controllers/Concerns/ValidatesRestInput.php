<?php

namespace App\Http\Controllers\Concerns;

use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use JsonException;
use stdClass;

trait ValidatesRestInput
{
    protected function validatedJson(Request $request, array $rules, bool $raw = false): array
    {
        abort_unless($request->isJson(), 415);
        try {
            $payload = json_decode($request->getContent(), flags: JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            abort(400);
        }
        if (! $payload instanceof stdClass) {
            $this->invalid(['body' => ['The request body must be a JSON object.']]);
        }
        // Strict inputs distinguish explicit null from strings converted to null by middleware.
        $validator = Validator::make($raw ? (array) $payload : $request->json()->all(), $rules);
        $errors = $validator->errors()->toArray();
        foreach (array_diff(array_keys((array) $payload), array_keys($rules)) as $field) {
            $errors[$field] = ['This field is not supported.'];
        }
        if ($errors !== []) {
            $this->invalid($errors);
        }

        return $validator->validated();
    }

    protected function invalid(array $errors): never
    {
        throw new HttpResponseException(response()->json([
            'type' => 'about:blank', 'title' => 'Unprocessable Content', 'status' => 422,
            'errors' => (object) $errors,
        ], 422, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']));
    }
}

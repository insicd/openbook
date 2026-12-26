<?php

namespace App\Http\Controllers\Rest\V1;

use App\Application\Services\LocalAccountDeletion;
use App\Http\Controllers\Concerns\ValidatesRestInput;
use App\Http\Controllers\Controller;
use App\Infrastructure\Auth\AccountDeletionCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

final class AccountDeletionController extends Controller
{
    use ValidatesRestInput;

    public function requestCode(Request $request): Response
    {
        $code = (string) random_int(10000000, 99999999);
        $key = $this->key($request);
        $request->user()->notify(new AccountDeletionCode($code));
        abort_unless(Cache::put($key, Hash::make($code), now()->addMinutes(AccountDeletionCode::MINUTES)), 503);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    public function destroy(Request $request, LocalAccountDeletion $deletion): Response
    {
        $data = $this->validatedJson($request, ['confirmationCode' => ['required', 'string', 'regex:/^[0-9]{8}$/D']], raw: true);
        $key = $this->key($request);
        $expected = Cache::get($key);
        if (! is_string($expected) || ! Hash::check($data['confirmationCode'], $expected)) {
            $this->invalid(['confirmationCode' => [__('deletion.invalid')]]);
        }

        try {
            $deletion->delete($request->user(), $request->user());
        } catch (ValidationException $exception) {
            $this->invalid($exception->errors());
        }
        Cache::forget($key);

        return response()->noContent()->header('Cache-Control', 'no-store');
    }

    private function key(Request $request): string
    {
        $user = $request->user();

        return 'delete-account:'.$user->id.':'.hash('sha256', $user->email.':'.$user->getAuthPassword().':'.$request->bearerToken());
    }
}

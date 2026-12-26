<?php

use App\Exceptions\EmailVerificationRequired;
use App\Http\Middleware\AuthenticateRest;
use App\Http\Middleware\EnsureAdmin;
use App\Http\Middleware\EnsureApplicationIsInstalled;
use App\Http\Middleware\EnsureStaff;
use App\Http\Middleware\RestPersonRequest;
use App\Http\Middleware\RestrictPublicWebVisibility;
use App\Http\Middleware\SetRestLocale;
use App\Http\Middleware\SetUserLocale;
use App\Infrastructure\Database\TransientConnectionHandler;
use App\Support\UserDate;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function () {
            Route::middleware('web')->group(base_path('routes/install.php'));

            // Nessun gruppo "web": gli endpoint di federazione sono stateless
            // (niente sessione, niente CSRF) e vengono consumati da altri
            // server, non da browser.
            Route::group([], base_path('routes/activitypub.php'));

            Route::group([], base_path('routes/cron.php'));

            Route::prefix('rest/v1')
                ->middleware([RestPersonRequest::class, 'throttle:60,1,rest-content:', AuthenticateRest::class, SetRestLocale::class])
                ->group(base_path('routes/rest.php'));
            Route::group([], base_path('routes/oauth.php'));
        },
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Device timezone is written by JavaScript and validated before use.
        $middleware->encryptCookies(except: [UserDate::COOKIE_NAME]);
        $middleware->web(append: [
            EnsureApplicationIsInstalled::class,
            SetUserLocale::class,
            RestrictPublicWebVisibility::class,
        ]);

        $middleware->alias([
            'staff' => EnsureStaff::class,
            'admin' => EnsureAdmin::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->render(function (AccessDeniedHttpException $exception, Request $request) {
            if (! $exception->getPrevious() instanceof EmailVerificationRequired) {
                return null;
            }

            if ($request->routeIs('rest.v1.*')) {
                return response()->json([
                    'type' => 'about:blank',
                    'title' => 'Forbidden',
                    'status' => 403,
                    'code' => 'emailVerificationRequired',
                ], 403, ['Content-Type' => 'application/problem+json', 'Cache-Control' => 'no-store']);
            }

            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'message' => $exception->getMessage(),
                    'code' => 'emailVerificationRequired',
                ], 403)->header('Cache-Control', 'no-store');
            }

            return redirect()->route('verification.notice');
        });

        $exceptions->render(function (Throwable $e, Request $request) {
            $handler = app(TransientConnectionHandler::class);

            if (! $handler->isTransient($e) || $request->expectsJson()) {
                return null;
            }

            return $handler->handle($request);
        });
    })->create();

Authenticate::redirectUsing(fn () => route('login'));

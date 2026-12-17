<?php

use App\Http\Middleware\EnsurePortalRole;
use App\Http\Middleware\ResolveKioskDevice;
use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // This app is API-only apart from the team-access web console, which
        // has no distinguishing URI prefix — only guests hitting one of its
        // named "portal.*" routes get redirected to its login page,
        // everything else falls through to the AuthenticationException JSON
        // handler below.
        Authenticate::redirectUsing(
            fn (Request $request) => str_starts_with((string) $request->route()?->getName(), 'portal.')
                ? route('portal.login')
                : null
        );

        $middleware->alias([
            'kiosk' => ResolveKioskDevice::class,
            'portal.role' => EnsurePortalRole::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The attendance-photo route is shared by Sanctum (Flutter) and the
        // portal (session) guards and has no HTML login page of its own, so
        // an unauthenticated hit must get the JSON 401 envelope rather than
        // Laravel's default redirect-to-`login` behavior (that route isn't
        // defined in this API-only app).
        $isApiRequest = fn (Request $request): bool => $request->is('api/*')
            || $request->expectsJson()
            || $request->routeIs('attendance-photos.show');

        $exceptions->shouldRenderJsonWhen($isApiRequest);

        $exceptions->render(function (ValidationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Validation failed', 422, $e->errors());
        });

        $exceptions->render(function (ModelNotFoundException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Resource not found', 404);
        });

        $exceptions->render(function (NotFoundHttpException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Resource not found', 404);
        });

        $exceptions->render(function (AuthenticationException $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            return ApiResponse::error('Unauthenticated', 401);
        });

        $exceptions->render(function (Throwable $e, Request $request) use ($isApiRequest) {
            if (! $isApiRequest($request)) {
                return null;
            }

            // Let other, more specific handlers above take any already-matched cases.
            if ($e instanceof HttpExceptionInterface && $e->getStatusCode() < 500) {
                return ApiResponse::error($e->getMessage() ?: 'Request failed', $e->getStatusCode());
            }

            if (config('app.debug')) {
                return null; // fall through to Laravel's default detailed renderer locally
            }

            return ApiResponse::error('Something went wrong. Please try again later.', 500);
        });
    })->create();

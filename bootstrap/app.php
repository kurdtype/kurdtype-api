<?php

use App\Exceptions\TestExpired;
use App\Http\Middleware\SetRequestLocale;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prepend(SetRequestLocale::class);
        $middleware->trustProxies(headers: Request::HEADER_X_FORWARDED_FOR);
        $middleware->redirectGuestsTo(fn () => null);
        $middleware->trimStrings(except: [
            fn (Request $request): bool => $request->is('api/v1/tests/*/finish'),
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->dontReport(TestExpired::class);

        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );

        $exceptions->render(fn (AuthenticationException $exception): JsonResponse => response()->json(
            ['message' => __('errors.unauthenticated')],
            401,
        ));

        $exceptions->render(fn (ThrottleRequestsException $exception): JsonResponse => response()->json(
            ['message' => __('errors.too_many_attempts')],
            429,
            $exception->getHeaders(),
        ));

        $exceptions->render(fn (PostTooLargeException $exception, Request $request): JsonResponse => $request->is('api/v1/me/avatar')
            ? response()->json(['message' => __('validation.custom.avatar.max'), 'errors' => ['avatar' => [__('validation.custom.avatar.max')]]], 422)
            : response()->json(['message' => __('errors.request_too_large')], 413));

        $exceptions->render(fn (AccessDeniedHttpException $exception): JsonResponse => response()->json(
            ['message' => __('errors.forbidden')],
            403,
        ));

        $exceptions->render(fn (NotFoundHttpException $exception): JsonResponse => response()->json(
            ['message' => __('errors.not_found')],
            404,
        ));

        $exceptions->render(fn (MethodNotAllowedHttpException $exception): JsonResponse => response()->json(
            ['message' => __('errors.method_not_allowed')],
            405,
            $exception->getHeaders(),
        ));

        $exceptions->respond(fn (Response $response): Response => $response->getStatusCode() === 500 && ! config('app.debug')
            ? response()->json(['message' => __('errors.server_error')], 500)
            : $response);
    })->create();

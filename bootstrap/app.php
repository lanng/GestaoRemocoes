<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RedirectAdminToNewUi;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->redirectGuestsTo(static fn (Request $request): string => $request->is('app', 'app/*')
            ? route('app.login')
            : route('filament.admin.auth.login'));

        $middleware->web(append: [
            HandleInertiaRequests::class,
        ]);

        $middleware->prependToPriorityList(
            AuthenticatesRequests::class,
            RedirectAdminToNewUi::class,
        );

        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR |
                Request::HEADER_X_FORWARDED_HOST |
                Request::HEADER_X_FORWARDED_PORT |
                Request::HEADER_X_FORWARDED_PROTO |
                Request::HEADER_X_FORWARDED_AWS_ELB,
        );
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->respond(static function (Response $response, Throwable $exception, Request $request): Response {
            if ($response->getStatusCode() !== 419) {
                return $response;
            }

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json([
                    'message' => 'Sua sessão expirou. Recarregue a página e tente novamente.',
                ], 419);
            }

            return back()->with('error', 'Sua sessão expirou. A página foi atualizada — tente novamente.');
        });
    })->create();

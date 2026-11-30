<?php

use App\Http\Middleware\AdminMiddleware;
use App\Http\Middleware\AsaasWebhookMiddleware;
use App\Http\Middleware\CheckCounterLicenseCompliance;
use App\Http\Middleware\CheckIsNotSubscriptionFree;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        // web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'admin' => AdminMiddleware::class,
            'not.free' => CheckIsNotSubscriptionFree::class,
            'not.compliant' => CheckCounterLicenseCompliance::class,
            // 'token.expiration' => \App\Http\Middleware\CheckTokenExpiration::class,
            'webhook.token' => AsaasWebhookMiddleware::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        // Same message shape the frontends already read from `data.message`,
        // in Portuguese and keeping the Retry-After / X-RateLimit-* headers.
        $exceptions->render(function (ThrottleRequestsException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'message' => 'Muitas tentativas. Aguarde um momento e tente novamente.',
                ], 429, $e->getHeaders());
            }
        });
    })->create();

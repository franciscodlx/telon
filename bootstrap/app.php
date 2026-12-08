<?php

use App\Application\Errors\InvalidSignature;
use App\Application\Errors\MalformedNotification;
use App\Application\Errors\NotFound;
use App\Application\Errors\PaymentProviderError;
use App\Domain\DomainError;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: function (): void {
            Route::middleware([])->group(base_path('routes/webhooks.php'));
            // Un celular no puede emitir cobros sin fin; la pantalla grande reutiliza sus QR.
            RateLimiter::for('votes', fn (Request $request) => Limit::perMinute(max(1, (int) config('telon.vote_rate_per_minute')))->by((string) $request->ip()));
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Detrás de cloudflared + Caddy (el contenedor solo escucha en 127.0.0.1): la IP real del
        // público viene en X-Forwarded-For. Sin esto el límite de votos vería a todos como una sola IP.
        $middleware->trustProxies(at: '*');
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*', 'webhooks/*') || $request->expectsJson(),
        );
        // Errores esperados del negocio: no se reportan como fallas, se traducen a HTTP.
        $exceptions->dontReport([DomainError::class, NotFound::class, InvalidSignature::class, MalformedNotification::class]);
        $exceptions->render(fn (DomainError $e) => response()->json(['error' => $e->getMessage()], 422));
        $exceptions->render(fn (NotFound $e) => response()->json(['error' => $e->getMessage()], 404));
        $exceptions->render(fn (InvalidSignature $e) => response()->json(['error' => 'Firma inválida'], 401));
        $exceptions->render(fn (MalformedNotification $e) => response()->json(['error' => $e->getMessage()], 400));
        // 424 y no 502/504: detrás de Cloudflare esos códigos se reemplazan por su página y se pierde el mensaje.
        $exceptions->render(fn (PaymentProviderError $e) => response()->json(['error' => 'El banco no respondió, intenta de nuevo'], 424));
    })->create();

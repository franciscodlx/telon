<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CSP de las pantallas: solo scripts propios (Vite compilado), WebSocket solo a Reverb, imágenes propias
 * o data: (los QR se dibujan como data URL). Los estilos en línea se permiten porque las barras del conteo
 * y los QR usan el atributo style. Con Vite en caliente (public/hot) no se aplica: inyecta scripts en línea.
 */
final class ContentSecurityPolicy
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);
        if (is_file(public_path('hot'))) {
            return $response;
        }

        $response->headers->set('Content-Security-Policy', self::policy());
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        return $response;
    }

    public static function policy(): string
    {
        $connect = ["'self'"];
        if (config('broadcasting.default') === 'reverb') {
            $scheme = config('telon.realtime.scheme') === 'https' ? 'wss' : 'ws';
            $connect[] = sprintf('%s://%s:%d', $scheme, config('telon.realtime.host'), (int) config('telon.realtime.port'));
        }

        return implode('; ', [
            "default-src 'self'",
            "script-src 'self'",
            "style-src 'self' 'unsafe-inline'",
            "img-src 'self' data: blob:",
            'connect-src '.implode(' ', $connect),
            "font-src 'self'",
            "object-src 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            "frame-ancestors 'none'",
        ]);
    }
}

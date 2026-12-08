<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Acciones de quien conduce la función: Authorization: Bearer <ADMIN_TOKEN>. */
final class RequireAdminToken
{
    public function handle(Request $request, Closure $next): Response
    {
        $expected = (string) config('telon.admin_token');
        $given = (string) $request->bearerToken();
        if ($expected === '' || $given === '' || ! hash_equals($expected, $given)) {
            return response()->json(['error' => 'Se requiere el token de operador'], Response::HTTP_UNAUTHORIZED);
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class ExigirCambioDePassword
{
    /**
     * Rutas disponibles mientras el usuario tiene una contraseña temporal.
     *
     * @var list<string>
     */
    private const RUTAS_PERMITIDAS = ['profile.edit', 'password.update', 'logout'];

    /**
     * Lleva a "Mi cuenta" a quien todavía usa la contraseña temporal que le entregó el admin.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->user()?->debe_cambiar_password && ! $request->routeIs(...self::RUTAS_PERMITIDAS)) {
            return redirect()->route('profile.edit');
        }

        return $next($request);
    }
}

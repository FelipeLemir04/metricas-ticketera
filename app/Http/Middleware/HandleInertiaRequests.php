<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'auth' => [
                'user' => $request->user()?->only(['id', 'name', 'email', 'rol']),
                'esAdmin' => (bool) $request->user()?->isAdmin(),
                'debeCambiarPassword' => (bool) $request->user()?->debe_cambiar_password,
            ],
            'flash' => [
                'mensaje' => fn () => $request->session()->get('mensaje'),
                'passwordTemporal' => fn () => $request->session()->get('passwordTemporal'),
            ],
        ];
    }
}

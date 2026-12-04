<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Update the user's password.
     *
     * Quien reemplaza una contraseña temporal sigue al panel; si no, vuelve a "Mi cuenta".
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate(
            [
                'current_password' => ['required', 'current_password'],
                'password' => ['required', Password::defaults(), 'confirmed', 'different:current_password'],
            ],
            ['password.different' => 'La nueva contraseña debe ser distinta de la actual.'],
        );

        $user = $request->user();
        $teniaPasswordTemporal = $user->debe_cambiar_password;

        $user->update([
            'password' => Hash::make($validated['password']),
            'debe_cambiar_password' => false,
        ]);

        if ($teniaPasswordTemporal) {
            return redirect()->route($user->isAdmin() ? 'admin.usuarios.index' : 'dashboard')
                ->with('mensaje', 'Contraseña actualizada. Ya puedes usar el panel.');
        }

        return back();
    }
}

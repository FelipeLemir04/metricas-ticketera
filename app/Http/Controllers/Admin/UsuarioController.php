<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AccionAuditoria;
use App\Enums\Rol;
use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\GuardarUsuarioRequest;
use App\Models\Equipo;
use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class UsuarioController extends Controller
{
    /**
     * Listado de usuarios del panel con sus equipos asignados.
     */
    public function index(): Response
    {
        return Inertia::render('Admin/Usuarios', [
            'usuarios' => User::query()
                ->with('equipos')
                ->orderBy('name')
                ->get()
                ->map(fn (User $usuario) => [
                    ...$usuario->only(['id', 'name', 'email', 'rol', 'activo', 'created_at']),
                    'equipo_ids' => $usuario->equipos->pluck('id')->all(),
                ]),
            'equipos' => Equipo::orderBy('nombre')->get(['id', 'nombre']),
            'roles' => collect(Rol::cases())->map(fn (Rol $rol) => [
                'valor' => $rol->value,
                'etiqueta' => $rol->etiqueta(),
                'descripcion' => $rol->descripcion(),
            ]),
        ]);
    }

    /**
     * Crea un usuario con una contraseña temporal que se muestra una sola vez y que debe cambiar al ingresar.
     */
    public function store(GuardarUsuarioRequest $request): RedirectResponse
    {
        $passwordTemporal = Str::password(12, symbols: false);
        ['usuario' => $datos, 'equipoIds' => $equipoIds] = $this->datosValidados($request);

        $usuario = DB::transaction(function () use ($request, $datos, $equipoIds, $passwordTemporal) {
            $usuario = User::create([
                ...$datos,
                'password' => $passwordTemporal,
                'debe_cambiar_password' => true,
            ]);

            $usuario->equipos()->sync($equipoIds);

            RegistroAuditoria::registrar(
                $request->user(),
                AccionAuditoria::UsuarioCreado,
                "Creó a {$usuario->email} como {$usuario->rol->etiqueta()}.",
                ['equipos' => ['antes' => [], 'despues' => $equipoIds]],
            );

            return $usuario;
        });

        return back()->with('passwordTemporal', [
            'email' => $usuario->email,
            'password' => $passwordTemporal,
            'motivo' => 'creado',
        ]);
    }

    /**
     * Actualiza datos, rol, equipos o estado de un usuario y registra lo que cambió.
     */
    public function update(GuardarUsuarioRequest $request, User $usuario): RedirectResponse
    {
        ['usuario' => $datos, 'equipoIds' => $equipoIds] = $this->datosValidados($request);

        DB::transaction(function () use ($request, $usuario, $datos, $equipoIds) {
            $equiposAntes = $usuario->equiposAsignados();

            $usuario->fill($datos);
            $cambios = collect($usuario->getDirty())
                ->map(fn ($valorNuevo, string $campo) => ['antes' => $usuario->getOriginal($campo), 'despues' => $usuario->getAttribute($campo)])
                ->all();
            $usuario->save();

            $resultado = $usuario->equipos()->sync($equipoIds);
            if ($resultado['attached'] !== [] || $resultado['detached'] !== []) {
                $cambios['equipos'] = ['antes' => $equiposAntes, 'despues' => $usuario->equiposAsignados()];
            }

            if ($cambios !== []) {
                RegistroAuditoria::registrar($request->user(), AccionAuditoria::UsuarioActualizado, "Actualizó a {$usuario->email}.", $cambios);
            }
        });

        return back()->with('mensaje', "Usuario {$usuario->email} actualizado.");
    }

    /**
     * Genera una nueva contraseña temporal para el usuario, que debe cambiar al ingresar.
     */
    public function restablecerPassword(Request $request, User $usuario): RedirectResponse
    {
        $passwordTemporal = Str::password(12, symbols: false);

        $usuario->update(['password' => $passwordTemporal, 'debe_cambiar_password' => true]);

        RegistroAuditoria::registrar($request->user(), AccionAuditoria::PasswordRestablecida, "Restableció la contraseña de {$usuario->email}.");

        return back()->with('passwordTemporal', [
            'email' => $usuario->email,
            'password' => $passwordTemporal,
            'motivo' => 'restablecido',
        ]);
    }

    /**
     * Elimina un usuario (un admin no puede eliminarse a sí mismo).
     */
    public function destroy(Request $request, User $usuario): RedirectResponse
    {
        abort_if($usuario->is($request->user()), 403, 'No puedes eliminar tu propia cuenta.');

        $usuario->delete();

        RegistroAuditoria::registrar($request->user(), AccionAuditoria::UsuarioEliminado, "Eliminó a {$usuario->email} ({$usuario->rol->etiqueta()}).");

        return back()->with('mensaje', "Usuario {$usuario->email} eliminado.");
    }

    /**
     * @return array{usuario: array{name: string, email: string, rol: string, activo: bool}, equipoIds: list<int>}
     */
    private function datosValidados(GuardarUsuarioRequest $request): array
    {
        $validados = $request->validated();

        // Solo el jefe tiene equipos asignados: el admin no ve tickets y el director los ve todos
        $equipoIds = $validados['rol'] === Rol::Jefe->value ? ($validados['equipo_ids'] ?? []) : [];

        return [
            'usuario' => [
                'name' => $validados['name'],
                'email' => $validados['email'],
                'rol' => $validados['rol'],
                'activo' => $validados['activo'] ?? true,
            ],
            'equipoIds' => array_values(array_map('intval', $equipoIds)),
        ];
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RegistroAuditoria;
use Inertia\Inertia;
use Inertia\Response;

class AuditoriaController extends Controller
{
    /**
     * Acciones de administración, de la más reciente a la más antigua.
     */
    public function index(): Response
    {
        return Inertia::render('Admin/Auditoria', [
            'registros' => RegistroAuditoria::query()
                ->latest('id')
                ->paginate(25)
                ->through(fn (RegistroAuditoria $registro) => [
                    'id' => $registro->id,
                    'fecha' => $registro->created_at->format('d/m/Y H:i'),
                    'autor' => $registro->autor_email,
                    'accion' => $registro->accion->value,
                    'accionEtiqueta' => $registro->accion->etiqueta(),
                    'descripcion' => $registro->descripcion,
                    'cambios' => $registro->cambios,
                ]),
        ]);
    }
}

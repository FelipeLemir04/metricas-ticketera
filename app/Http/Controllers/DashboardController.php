<?php

namespace App\Http\Controllers;

use App\Http\Requests\FiltrarDashboardRequest;
use App\Models\Equipo;
use App\Services\TicketeraService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    /**
     * Dashboard de los tickets que atiende el equipo seleccionado.
     *
     * Un jefe solo ve los equipos que tiene asignados y el director general ve todos. El admin
     * no ve tickets: únicamente administra usuarios, así que se le envía a esa sección.
     *
     * Los datos van en closures: al filtrar la tabla el frontend pide solo `tickets` y `filtros`
     * (recarga parcial) y no se recalculan los gráficos.
     */
    public function __invoke(FiltrarDashboardRequest $request, TicketeraService $ticketera): Response|RedirectResponse
    {
        $user = $request->user();

        if ($user->isAdmin()) {
            return redirect()->route('admin.usuarios.index');
        }

        $asignados = $user->equiposAsignados();

        $equiposVisibles = Equipo::query()
            ->unless($user->veTodosLosEquipos(), fn ($query) => $query->whereIn('id', $asignados))
            ->orderBy('nombre')
            ->get(['id', 'nombre']);

        abort_if($equiposVisibles->isEmpty(), 403, 'No tienes equipos asignados. Contacta al administrador del panel.');

        if ($request->filled('equipo')) {
            $equipoId = $request->integer('equipo');

            abort_unless($equiposVisibles->contains('id', $equipoId), 403, 'No tienes acceso a ese equipo.');
        } else {
            // El director no tiene equipos asignados: empieza por el primero de la lista
            $equipoId = collect($asignados)->first(fn ($id) => $equiposVisibles->contains('id', $id))
                ?? $equiposVisibles->first()->id;
        }

        $anio = $request->anio();
        $filtros = $request->filtrosTabla();

        return Inertia::render('DashboardTics', [
            'anioSeleccionado' => $anio === null ? '' : (string) $anio,
            'equipos' => $equiposVisibles,
            'equipoSeleccionado' => $equiposVisibles->firstWhere('id', $equipoId),
            'metricas' => fn () => $ticketera->metricasDashboard($equipoId, $anio),
            'opcionesFiltros' => fn () => $ticketera->opcionesFiltros($equipoId),
            'filtros' => $filtros,
            'tickets' => fn () => $ticketera->ticketsPaginados($equipoId, $anio, $filtros),
            // Sección "Resumen del hospital": solo para el director general
            'resumenHospital' => fn () => $user->veTodosLosEquipos()
                ? $ticketera->resumenHospital($equiposVisibles, $anio)
                : null,
        ]);
    }
}

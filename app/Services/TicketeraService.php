<?php

namespace App\Services;

use App\Models\Equipo;
use Carbon\Carbon;
use Closure;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Consultas de solo lectura sobre la base de la ticketera del hospital.
 *
 * Cada ticket lo atiende un equipo ("ticketera", tabla `ticketera_ticket`) y lo solicita un
 * departamento (`ticket.departamento_id`). El dashboard muestra lo que atiende un equipo.
 *
 * Las métricas se guardan en caché unos minutos (`services.ticketera.minutos_cache`) para no
 * repetir las mismas consultas a la base remota en cada visita; la tabla de tickets no se cachea.
 */
class TicketeraService
{
    public const TICKETS_POR_PAGINA = 15;

    /**
     * Nombre de quien cerró el ticket (`t.cerrado_por`, con `users` unido como `u`).
     *
     * La ticketera elimina usuarios pero sus tickets conservan el id: cada uno se muestra por
     * separado para no sumar a varias personas bajo un mismo nombre.
     */
    private const NOMBRE_TECNICO = 'IFNULL(u.name_and_surname, CONCAT("Usuario eliminado #", t.cerrado_por))';

    private function conexion(): ConnectionInterface
    {
        return DB::connection('ticketera');
    }

    /**
     * Id del estado "Cerrado" en la tabla `estado` de la ticketera.
     */
    private function estadoCerradoId(): int
    {
        return (int) config('services.ticketera.estado_cerrado_id');
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $consulta
     * @return T
     */
    private function enCache(string $clave, Closure $consulta): mixed
    {
        return Cache::remember(
            "ticketera:{$clave}",
            now()->addMinutes((int) config('services.ticketera.minutos_cache')),
            $consulta,
        );
    }

    /**
     * Estados de la ticketera, por id.
     *
     * En caché solo se guardan arreglos y escalares: `cache.serializable_classes` impide
     * reconstruir objetos (como una Collection) al leerlos.
     *
     * @return Collection<int, string>
     */
    private function estados(): Collection
    {
        return collect($this->enCache('estados', fn () => $this->conexion()->table('estado')->orderBy('id')->pluck('nombre', 'id')->all()));
    }

    /**
     * Tickets (alias `t`) atendidos por el equipo, opcionalmente filtrados por año de creación.
     */
    private function ticketsDelEquipo(int $equipoId, ?int $anio = null): Builder
    {
        return $this->ticketsDeLosEquipos([$equipoId], $anio);
    }

    /**
     * Tickets (alias `t`) atendidos por cualquiera de los equipos; `tt.ticketera_id` indica cuál.
     *
     * @param  list<int>  $equipoIds
     */
    private function ticketsDeLosEquipos(array $equipoIds, ?int $anio = null): Builder
    {
        return $this->conexion()->table('ticket as t')
            ->join('ticketera_ticket as tt', function (JoinClause $join) use ($equipoIds) {
                $join->on('tt.ticket_id', '=', 't.id')
                    ->where('tt.type', 'ticket')
                    ->whereIn('tt.ticketera_id', $equipoIds);
            })
            ->when($anio, fn (Builder $q) => $q->whereYear('t.created_at', $anio));
    }

    /**
     * Ids de los equipos (ticketeras) que tienen tickets en la ticketera.
     *
     * @return list<int>
     */
    public function idsDeEquiposConTickets(): array
    {
        return $this->conexion()->table('ticketera_ticket')
            ->where('type', 'ticket')
            ->distinct()
            ->orderBy('ticketera_id')
            ->pluck('ticketera_id')
            ->map(fn ($id) => (int) $id)
            ->all();
    }

    /**
     * Comparativa de todos los equipos y tickets cerrados por mes, para el resumen del director general.
     *
     * Sin año seleccionado, la tendencia cubre los últimos 12 meses; con año, sus meses hasta hoy.
     *
     * @param  Collection<int, Equipo>  $equipos
     * @return array{porEquipo: list<array{id: int, nombre: string, total: int, por_estado: array<string, int>}>, tendenciaMensual: list<array{mes: string, cantidad: int}>}
     */
    public function resumenHospital(Collection $equipos, ?int $anio): array
    {
        $equipoIds = $equipos->pluck('id')->sort()->values()->all();
        $estados = $this->estados();

        // Se cachean solo los conteos: los nombres de los equipos se editan en el panel
        $clave = 'resumen:'.($anio ?? 'todos').':'.implode(',', $equipoIds);
        ['conteos' => $conteos, 'tendenciaMensual' => $tendenciaMensual] = $this->enCache($clave, fn () => [
            'conteos' => $this->ticketsDeLosEquipos($equipoIds, $anio)
                ->select('tt.ticketera_id', 't.estado_id', DB::raw('COUNT(t.id) as cantidad'))
                ->groupBy('tt.ticketera_id', 't.estado_id')
                ->get()
                ->map(fn (object $fila) => [
                    'equipo_id' => (int) $fila->ticketera_id,
                    'estado_id' => (int) $fila->estado_id,
                    'cantidad' => (int) $fila->cantidad,
                ])
                ->all(),
            'tendenciaMensual' => $this->cerradosPorMes($equipoIds, $anio),
        ]);

        $conteosPorEquipo = collect($conteos)->groupBy('equipo_id');

        $porEquipo = $equipos->map(function (Equipo $equipo) use ($conteosPorEquipo, $estados) {
            $conteosDelEquipo = $conteosPorEquipo->get($equipo->id, collect());

            return [
                'id' => $equipo->id,
                'nombre' => $equipo->nombre,
                'total' => (int) $conteosDelEquipo->sum('cantidad'),
                'por_estado' => $estados->mapWithKeys(fn (string $nombre, int $estadoId) => [
                    $nombre => (int) ($conteosDelEquipo->firstWhere('estado_id', $estadoId)['cantidad'] ?? 0),
                ])->all(),
            ];
        })->values()->all();

        return [
            'porEquipo' => $porEquipo,
            'tendenciaMensual' => $tendenciaMensual,
        ];
    }

    /**
     * Tickets cerrados en cada mes del período, con los meses sin cierres en cero.
     *
     * La ticketera no guarda la fecha de cierre: al cerrar se actualiza el ticket, así que se usa
     * el `updated_at` de los tickets que siguen cerrados (igual que la columna de cierre de la tabla).
     *
     * @param  list<int>  $equipoIds
     * @return list<array{mes: string, cantidad: int}>
     */
    private function cerradosPorMes(array $equipoIds, ?int $anio): array
    {
        $mesActual = now()->startOfMonth();

        $meses = $anio
            ? collect(range(1, 12))
                ->map(fn (int $mes) => Carbon::create($anio, $mes))
                ->filter(fn (Carbon $mes) => $mes->lte($mesActual))
                ->values()
            : collect(range(11, 0))->map(fn (int $mesesAtras) => $mesActual->copy()->subMonths($mesesAtras));

        if ($meses->isEmpty()) {
            return [];
        }

        $cantidadPorMes = $this->ticketsDeLosEquipos($equipoIds)
            ->where('t.estado_id', $this->estadoCerradoId())
            ->whereBetween('t.updated_at', [$meses->first()->copy()->startOfMonth(), $meses->last()->copy()->endOfMonth()])
            ->select(DB::raw('DATE_FORMAT(t.updated_at, "%Y-%m") as mes'), DB::raw('COUNT(t.id) as cantidad'))
            ->groupBy('mes')
            ->pluck('cantidad', 'mes');

        return $meses->map(fn (Carbon $mes) => [
            'mes' => $mes->format('Y-m'),
            'cantidad' => (int) ($cantidadPorMes[$mes->format('Y-m')] ?? 0),
        ])->all();
    }

    /**
     * KPIs y gráficos del dashboard para un equipo en el período.
     *
     * @return array{kpis: array{total: int, por_estado: list<array{estado: string, cantidad: int}>}, cerradosPorTecnico: list<array{tecnico: string, cantidad: int}>, pedidosPorDepartamento: list<array{departamento: string, cantidad: int}>}
     */
    public function metricasDashboard(int $equipoId, ?int $anio): array
    {
        return $this->enCache("metricas:{$equipoId}:".($anio ?? 'todos'), function () use ($equipoId, $anio) {
            $cantidadPorEstado = $this->ticketsDelEquipo($equipoId, $anio)
                ->select('t.estado_id', DB::raw('COUNT(t.id) as cantidad'))
                ->groupBy('t.estado_id')
                ->pluck('cantidad', 'estado_id');

            $cerradosPorTecnico = $this->ticketsDelEquipo($equipoId, $anio)
                ->leftJoin('users as u', 't.cerrado_por', '=', 'u.id')
                ->where('t.estado_id', $this->estadoCerradoId())
                ->whereNotNull('t.cerrado_por')
                ->select(DB::raw(self::NOMBRE_TECNICO.' as tecnico'), DB::raw('COUNT(t.id) as cantidad'))
                ->groupBy('tecnico')
                ->orderByDesc('cantidad')
                ->get();

            $pedidosPorDepartamento = $this->ticketsDelEquipo($equipoId, $anio)
                ->leftJoin('departamento as d', 't.departamento_id', '=', 'd.id')
                ->select(DB::raw('IFNULL(d.nombre, "Sin departamento") as departamento'), DB::raw('COUNT(t.id) as cantidad'))
                ->groupBy('departamento')
                ->orderByDesc('cantidad')
                ->get();

            return [
                'kpis' => [
                    // Incluye tickets cuyo estado no figura en la tabla `estado`
                    'total' => (int) $cantidadPorEstado->sum(),
                    'por_estado' => $this->estados()->map(fn (string $nombre, int $estadoId) => [
                        'estado' => $nombre,
                        'cantidad' => (int) ($cantidadPorEstado[$estadoId] ?? 0),
                    ])->values()->all(),
                ],
                'cerradosPorTecnico' => $cerradosPorTecnico
                    ->map(fn (object $fila) => ['tecnico' => $fila->tecnico, 'cantidad' => (int) $fila->cantidad])
                    ->all(),
                'pedidosPorDepartamento' => $pedidosPorDepartamento
                    ->map(fn (object $fila) => ['departamento' => $fila->departamento, 'cantidad' => (int) $fila->cantidad])
                    ->all(),
            ];
        });
    }

    /**
     * Opciones de los filtros (años, técnicos, estados y solicitantes) con todo el historial del equipo.
     *
     * @return array{anios: list<int>, tecnicos: list<array{id: int, nombre: string}>, estados: list<array{id: int, nombre: string}>, solicitantes: list<array{id: int, nombre: string}>}
     */
    public function opcionesFiltros(int $equipoId): array
    {
        return $this->enCache("filtros:{$equipoId}", function () use ($equipoId) {
            $anios = $this->ticketsDelEquipo($equipoId)
                ->whereNotNull('t.created_at')
                ->select(DB::raw('YEAR(t.created_at) as anio'))
                ->distinct()
                ->orderByDesc('anio')
                ->pluck('anio');

            $tecnicos = $this->ticketsDelEquipo($equipoId)
                ->leftJoin('users as u', 't.cerrado_por', '=', 'u.id')
                ->whereNotNull('t.cerrado_por')
                ->select('t.cerrado_por as id', DB::raw(self::NOMBRE_TECNICO.' as nombre'))
                ->distinct()
                ->orderBy('nombre')
                ->get();

            // Id 0 agrupa los tickets sin departamento (o con uno que ya no existe)
            $solicitantes = $this->ticketsDelEquipo($equipoId)
                ->leftJoin('departamento as d', 't.departamento_id', '=', 'd.id')
                ->select(DB::raw('IFNULL(d.id, 0) as id'), DB::raw('IFNULL(d.nombre, "Sin departamento") as nombre'))
                ->distinct()
                ->orderBy('nombre')
                ->get();

            $comoOpciones = fn (Collection $filas) => $filas
                ->map(fn (object $fila) => ['id' => (int) $fila->id, 'nombre' => $fila->nombre])
                ->values()
                ->all();

            return [
                'anios' => $anios->map(fn ($anio) => (int) $anio)->all(),
                'tecnicos' => $comoOpciones($tecnicos),
                'estados' => $this->estados()
                    ->map(fn (string $nombre, int $id) => ['id' => $id, 'nombre' => $nombre])
                    ->sortBy('nombre')
                    ->values()
                    ->all(),
                'solicitantes' => $comoOpciones($solicitantes),
            ];
        });
    }

    /**
     * Página de la tabla de tickets del equipo, filtrada en la base de la ticketera.
     *
     * @param  array{nro?: ?string, tecnico?: ?int, estado?: ?int, solicitante?: ?int, fecha?: ?string}  $filtros
     */
    public function ticketsPaginados(int $equipoId, ?int $anio, array $filtros): LengthAwarePaginator
    {
        $solicitante = $filtros['solicitante'] ?? null;

        return $this->ticketsDelEquipo($equipoId, $anio)
            ->leftJoin('estado as e', 't.estado_id', '=', 'e.id')
            ->leftJoin('prioridad as p', 't.prioridad_id', '=', 'p.id')
            ->leftJoin('tipo_problemas as tp', 't.tipo_problema_id', '=', 'tp.id')
            ->leftJoin('departamento as d', 't.departamento_id', '=', 'd.id')
            ->leftJoin('users as u', 't.cerrado_por', '=', 'u.id')
            ->when($filtros['nro'] ?? null, fn (Builder $q, string $nro) => $q->where('t.id', 'like', "%{$nro}%"))
            ->when($filtros['tecnico'] ?? null, fn (Builder $q, int $tecnicoId) => $q->where('t.cerrado_por', $tecnicoId))
            ->when($filtros['estado'] ?? null, fn (Builder $q, int $estadoId) => $q->where('t.estado_id', $estadoId))
            ->when($solicitante !== null, fn (Builder $q) => $solicitante === 0
                ? $q->whereNull('d.id')
                : $q->where('t.departamento_id', $solicitante))
            ->when($filtros['fecha'] ?? null, fn (Builder $q, string $fecha) => $q->whereDate('t.created_at', $fecha))
            ->select(
                't.id as Nro_Ticket',
                't.asunto as Asunto',
                'e.nombre as Estado',
                'p.nombre as Prioridad',
                DB::raw('IFNULL(tp.nombre, "Sin clasificar") as Tipo_Problema'),
                DB::raw('IFNULL(d.nombre, "Sin departamento") as Departamento'),
                DB::raw('IF(t.cerrado_por IS NULL, "Sin asignar", '.self::NOMBRE_TECNICO.') as Tecnico'),
                DB::raw('DATE_FORMAT(t.created_at, "%d/%m/%Y") as Fecha_Creacion'),
            )
            // La ticketera no guarda la fecha de cierre: al cerrar se actualiza el ticket, así que updated_at la refleja
            ->selectRaw('IF(t.estado_id = ?, DATE_FORMAT(t.updated_at, "%d/%m/%Y"), NULL) as Fecha_Cierre', [$this->estadoCerradoId()])
            ->orderByDesc('t.id')
            ->paginate(self::TICKETS_POR_PAGINA)
            ->withQueryString();
    }
}

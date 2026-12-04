<?php

namespace App\Console\Commands;

use App\Models\Equipo;
use App\Services\TicketeraService;
use Illuminate\Console\Command;

class SincronizarEquipos extends Command
{
    /**
     * @var string
     */
    protected $signature = 'equipos:sincronizar';

    /**
     * @var string
     */
    protected $description = 'Agrega al panel los equipos nuevos de la ticketera e informa los que no tienen tickets';

    /**
     * Los equipos nuevos se crean con el nombre "Ticketera {id}" para renombrarlos desde la
     * administración. Los que no tienen tickets solo se informan: pueden tener jefes asignados.
     */
    public function handle(TicketeraService $ticketera): int
    {
        $idsEnTicketera = collect($ticketera->idsDeEquiposConTickets());
        $idsEnPanel = Equipo::pluck('id')->map(fn ($id) => (int) $id);

        $nuevos = $idsEnTicketera->diff($idsEnPanel)->values();

        foreach ($nuevos as $equipoId) {
            Equipo::forceCreate(['id' => $equipoId, 'nombre' => "Ticketera {$equipoId}"]);
        }

        if ($nuevos->isEmpty()) {
            $this->info('No hay equipos nuevos en la ticketera.');
        } else {
            $this->info('Equipos agregados (renómbralos en Administración > Equipos): '.$nuevos->implode(', '));
        }

        $sinTickets = $idsEnPanel->diff($idsEnTicketera)->values();

        if ($sinTickets->isNotEmpty()) {
            $this->warn('Equipos del panel sin tickets en la ticketera: '.$sinTickets->implode(', '));
        }

        return self::SUCCESS;
    }
}

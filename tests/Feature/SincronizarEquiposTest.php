<?php

namespace Tests\Feature;

use App\Models\Equipo;
use App\Services\TicketeraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Mockery\MockInterface;
use Tests\TestCase;

class SincronizarEquiposTest extends TestCase
{
    use RefreshDatabase;

    public function test_agrega_los_equipos_nuevos_e_informa_los_que_no_tienen_tickets(): void
    {
        // El panel trae los equipos 1-7 y 9-11; en la ticketera aparece el 12 y el 3 ya no tiene tickets
        $this->mock(TicketeraService::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('idsDeEquiposConTickets')
            ->once()
            ->andReturn([1, 2, 4, 5, 6, 7, 9, 10, 11, 12]));

        $this->artisan('equipos:sincronizar')
            ->expectsOutputToContain('Equipos agregados (renómbralos en Administración > Equipos): 12')
            ->expectsOutputToContain('Equipos del panel sin tickets en la ticketera: 3')
            ->assertSuccessful();

        $this->assertSame('Ticketera 12', Equipo::find(12)->nombre);
        $this->assertModelExists(Equipo::find(3));
        $this->assertDatabaseCount('equipos', 11);
    }

    public function test_sin_cambios_no_modifica_los_equipos(): void
    {
        $this->mock(TicketeraService::class, fn (MockInterface $mock) => $mock
            ->shouldReceive('idsDeEquiposConTickets')
            ->once()
            ->andReturn([1, 2, 3, 4, 5, 6, 7, 9, 10, 11]));

        $this->artisan('equipos:sincronizar')
            ->expectsOutput('No hay equipos nuevos en la ticketera.')
            ->doesntExpectOutputToContain('sin tickets')
            ->assertSuccessful();

        $this->assertDatabaseCount('equipos', 10);
    }
}

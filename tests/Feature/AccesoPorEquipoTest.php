<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TicketeraService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class AccesoPorEquipoTest extends TestCase
{
    use RefreshDatabase;

    // Equipos cargados por la migración `create_equipos_table`
    private const INFORMATICA = 4;

    private const RRHH = 7;

    private const BIENES_E_INSUMOS = 9;

    private const COMUNICACION = 10;

    /**
     * La ticketera es una base remota: se reemplaza por un doble.
     *
     * @param  int|null  $equipoEsperado  equipo con el que deben pedirse las métricas (null = nunca)
     * @param  bool  $conResumenHospital  si debe pedirse el resumen de todos los equipos (solo el director)
     */
    private function simularTicketera(?int $equipoEsperado, bool $conResumenHospital = false, ?int $anio = null): MockInterface
    {
        return $this->mock(TicketeraService::class, function (MockInterface $mock) use ($equipoEsperado, $conResumenHospital, $anio) {
            if ($equipoEsperado === null) {
                $mock->shouldNotReceive('metricasDashboard', 'opcionesFiltros', 'ticketsPaginados');
            } else {
                $mock->shouldReceive('metricasDashboard')->once()->with($equipoEsperado, $anio)->andReturn([]);
                $mock->shouldReceive('opcionesFiltros')->once()->with($equipoEsperado)->andReturn([]);
                $mock->shouldReceive('ticketsPaginados')->byDefault()->andReturn(new LengthAwarePaginator([], 0, TicketeraService::TICKETS_POR_PAGINA));
            }

            if ($conResumenHospital) {
                $mock->shouldReceive('resumenHospital')
                    ->once()
                    ->with(Mockery::on(fn ($equipos) => $equipos->count() === 10), $anio)
                    ->andReturn(['porEquipo' => [], 'tendenciaMensual' => []]);
            } else {
                $mock->shouldNotReceive('resumenHospital');
            }
        });
    }

    public function test_jefe_ve_solo_sus_equipos_y_por_defecto_el_primero_asignado(): void
    {
        $this->simularTicketera(self::RRHH);
        $jefe = User::factory()->jefeDe([self::RRHH, self::INFORMATICA])->create();

        $response = $this->actingAs($jefe)->get('/');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('DashboardTics')
            ->where('equipoSeleccionado.id', self::RRHH)
            ->where('equipoSeleccionado.nombre', 'RRHH')
            ->where('equipos', fn ($equipos) => collect($equipos)->pluck('id')->sort()->values()->all() === [self::INFORMATICA, self::RRHH])
            ->where('resumenHospital', null)
        );
    }

    public function test_jefe_puede_cambiar_entre_sus_equipos(): void
    {
        $this->simularTicketera(self::INFORMATICA);
        $jefe = User::factory()->jefeDe([self::RRHH, self::INFORMATICA])->create();

        $response = $this->actingAs($jefe)->get('/?equipo='.self::INFORMATICA);

        $response->assertInertia(fn (Assert $page) => $page->where('equipoSeleccionado.id', self::INFORMATICA));
    }

    public function test_jefe_no_puede_ver_un_equipo_que_no_tiene_asignado(): void
    {
        $this->simularTicketera(null);
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->create();

        $response = $this->actingAs($jefe)->get('/?equipo='.self::BIENES_E_INSUMOS);

        $response->assertForbidden();
    }

    public function test_jefe_sin_equipos_asignados_no_puede_ver_el_dashboard(): void
    {
        $this->simularTicketera(null);
        $jefe = User::factory()->jefeDe([])->create();

        $response = $this->actingAs($jefe)->get('/');

        $response->assertForbidden();
    }

    public function test_director_ve_todos_los_equipos_y_por_defecto_el_primero_por_nombre(): void
    {
        $this->simularTicketera(self::COMUNICACION, conResumenHospital: true);
        $director = User::factory()->director()->create();

        $response = $this->actingAs($director)->get('/');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('DashboardTics')
            ->where('equipoSeleccionado.id', self::COMUNICACION)
            ->has('equipos', 10)
            ->has('resumenHospital.porEquipo')
            ->has('resumenHospital.tendenciaMensual')
        );
    }

    public function test_director_puede_ver_cualquier_equipo(): void
    {
        $this->simularTicketera(self::BIENES_E_INSUMOS, conResumenHospital: true);
        $director = User::factory()->director()->create();

        $response = $this->actingAs($director)->get('/?equipo='.self::BIENES_E_INSUMOS);

        $response->assertInertia(fn (Assert $page) => $page->where('equipoSeleccionado.id', self::BIENES_E_INSUMOS));
    }

    public function test_el_anio_y_los_filtros_de_la_tabla_se_aplican_en_el_servidor(): void
    {
        $ticketera = $this->simularTicketera(self::INFORMATICA, anio: 2025);
        $ticketera->shouldReceive('ticketsPaginados')
            ->once()
            ->with(self::INFORMATICA, 2025, ['nro' => '71', 'tecnico' => 3, 'estado' => 4, 'solicitante' => 0, 'fecha' => '2025-03-10'])
            ->andReturn(new LengthAwarePaginator([], 0, TicketeraService::TICKETS_POR_PAGINA));
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->create();

        $response = $this->actingAs($jefe)->get('/?anio=2025&nro=71&tecnico=3&estado=4&solicitante=0&fecha=2025-03-10');

        $response->assertInertia(fn (Assert $page) => $page
            ->where('anioSeleccionado', '2025')
            ->where('filtros.tecnico', 3)
            ->where('filtros.solicitante', 0)
            ->etc()
        );
    }

    public function test_filtrar_la_tabla_no_vuelve_a_calcular_las_metricas(): void
    {
        $ticketera = $this->simularTicketera(self::INFORMATICA);
        $ticketera->shouldReceive('ticketsPaginados')->twice()->andReturn(new LengthAwarePaginator([], 0, TicketeraService::TICKETS_POR_PAGINA));
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->create();

        $response = $this->actingAs($jefe)->get('/');

        $response->assertInertia(fn (Assert $page) => $page
            ->reloadOnly(['tickets', 'filtros'], fn (Assert $reload) => $reload
                ->has('tickets')
                ->missing('metricas')
                ->missing('opcionesFiltros')
                ->missing('resumenHospital')
            )
        );
    }

    /**
     * @return array<string, array{string}>
     */
    public static function parametrosInvalidos(): array
    {
        return [
            'año como arreglo' => ['anio[]=2025'],
            'año que no es número' => ['anio=dosmil'],
            'número de ticket con letras' => ['nro=71a'],
            'fecha con otro formato' => ['fecha=10/03/2025'],
        ];
    }

    #[DataProvider('parametrosInvalidos')]
    public function test_un_parametro_invalido_lleva_al_dashboard_sin_filtros(string $consulta): void
    {
        $this->simularTicketera(null);
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->create();

        $response = $this->actingAs($jefe)->get('/?'.$consulta);

        $response->assertRedirect(route('dashboard'));
    }

    public function test_admin_no_ve_los_graficos_y_es_enviado_a_usuarios(): void
    {
        $this->simularTicketera(null);
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)->get('/?equipo='.self::INFORMATICA);

        $response->assertRedirect(route('admin.usuarios.index'));
    }

    public function test_usuario_desactivado_no_puede_iniciar_sesion(): void
    {
        $usuario = User::factory()->jefeDe([self::INFORMATICA])->inactivo()->create();

        $response = $this->post('/login', ['email' => $usuario->email, 'password' => 'password']);

        $response->assertSessionHasErrors(['email' => 'Estas credenciales no coinciden con nuestros registros.']);
        $this->assertGuest();
    }

    public function test_usuario_desactivado_con_sesion_abierta_es_desconectado(): void
    {
        $usuario = User::factory()->jefeDe([self::INFORMATICA])->inactivo()->create();

        $response = $this->actingAs($usuario)->get('/');

        $response->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_solo_los_admin_pueden_administrar_usuarios(): void
    {
        $this->assertTrue(Gate::forUser(User::factory()->admin()->make())->allows('administrar-usuarios'));
        $this->assertFalse(Gate::forUser(User::factory()->jefeDe([self::INFORMATICA])->make())->allows('administrar-usuarios'));
        $this->assertFalse(Gate::forUser(User::factory()->director()->make())->allows('administrar-usuarios'));
    }
}

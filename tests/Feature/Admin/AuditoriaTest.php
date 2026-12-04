<?php

namespace Tests\Feature\Admin;

use App\Enums\AccionAuditoria;
use App\Models\RegistroAuditoria;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AuditoriaTest extends TestCase
{
    use RefreshDatabase;

    // Equipos cargados por la migración `create_equipos_table`
    private const INFORMATICA = 4;

    private const RRHH = 7;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create(['email' => 'admin@hu.cl']);
    }

    public function test_crear_un_usuario_queda_registrado(): void
    {
        $this->actingAs($this->admin)->post('/admin/usuarios', [
            'name' => 'María Pérez',
            'email' => 'maria@hu.cl',
            'rol' => 'jefe',
            'equipo_ids' => [self::RRHH],
        ]);

        $registro = RegistroAuditoria::sole();
        $this->assertSame(AccionAuditoria::UsuarioCreado, $registro->accion);
        $this->assertSame('admin@hu.cl', $registro->autor_email);
        $this->assertSame('Creó a maria@hu.cl como Jefe de área.', $registro->descripcion);
    }

    public function test_actualizar_un_usuario_registra_lo_que_cambio(): void
    {
        $jefe = User::factory()->jefeDe([self::RRHH])->create();

        $this->actingAs($this->admin)->put("/admin/usuarios/{$jefe->id}", [
            'name' => $jefe->name,
            'email' => $jefe->email,
            'rol' => 'jefe',
            'equipo_ids' => [self::RRHH, self::INFORMATICA],
            'activo' => false,
        ]);

        $registro = RegistroAuditoria::sole();
        $this->assertSame(AccionAuditoria::UsuarioActualizado, $registro->accion);
        $this->assertSame([
            'activo' => ['antes' => true, 'despues' => false],
            'equipos' => ['antes' => [self::RRHH], 'despues' => [self::RRHH, self::INFORMATICA]],
        ], $registro->cambios);
    }

    public function test_guardar_un_usuario_sin_cambios_no_se_registra(): void
    {
        $jefe = User::factory()->jefeDe([self::RRHH])->create();

        $this->actingAs($this->admin)->put("/admin/usuarios/{$jefe->id}", [
            'name' => $jefe->name,
            'email' => $jefe->email,
            'rol' => 'jefe',
            'equipo_ids' => [self::RRHH],
            'activo' => true,
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseCount('registros_auditoria', 0);
    }

    public function test_restablecer_la_contrasena_y_eliminar_quedan_registrados(): void
    {
        $jefe = User::factory()->jefeDe([self::RRHH])->create(['email' => 'jefe@hu.cl']);

        $this->actingAs($this->admin)->post("/admin/usuarios/{$jefe->id}/restablecer-password");
        $this->actingAs($this->admin)->delete("/admin/usuarios/{$jefe->id}");

        $this->assertSame(
            ['Restableció la contraseña de jefe@hu.cl.', 'Eliminó a jefe@hu.cl (Jefe de área).'],
            RegistroAuditoria::orderBy('id')->pluck('descripcion')->all(),
        );
    }

    public function test_renombrar_un_equipo_registra_el_nombre_anterior(): void
    {
        $this->actingAs($this->admin)->put('/admin/equipos/2', ['nombre' => 'Mantenimiento']);

        $registro = RegistroAuditoria::sole();
        $this->assertSame(AccionAuditoria::EquipoRenombrado, $registro->accion);
        $this->assertSame(['nombre' => ['antes' => 'Ticketera 2', 'despues' => 'Mantenimiento']], $registro->cambios);
    }

    public function test_admin_ve_el_registro_de_auditoria(): void
    {
        RegistroAuditoria::registrar($this->admin, AccionAuditoria::EquipoRenombrado, 'Renombró el equipo 2.');

        $response = $this->actingAs($this->admin)->get('/admin/auditoria');

        $response->assertInertia(fn (Assert $page) => $page
            ->component('Admin/Auditoria')
            ->has('registros.data', 1)
            ->where('registros.data.0.autor', 'admin@hu.cl')
            ->where('registros.data.0.accionEtiqueta', 'Equipo renombrado')
        );
    }

    public function test_jefe_no_puede_ver_la_auditoria(): void
    {
        $jefe = User::factory()->jefeDe([self::RRHH])->create();

        $this->actingAs($jefe)->get('/admin/auditoria')->assertForbidden();
    }
}

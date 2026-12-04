<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class CambioDePasswordObligatorioTest extends TestCase
{
    use RefreshDatabase;

    private const INFORMATICA = 4;

    public function test_un_usuario_creado_por_el_admin_debe_cambiar_su_contrasena(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->post('/admin/usuarios', [
            'name' => 'María Pérez',
            'email' => 'maria@hu.cl',
            'rol' => 'jefe',
            'equipo_ids' => [self::INFORMATICA],
        ]);

        $this->assertTrue(User::where('email', 'maria@hu.cl')->firstOrFail()->debe_cambiar_password);
    }

    public function test_restablecer_la_contrasena_obliga_a_cambiarla(): void
    {
        $admin = User::factory()->admin()->create();
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->create();

        $this->actingAs($admin)->post("/admin/usuarios/{$jefe->id}/restablecer-password");

        $this->assertTrue($jefe->refresh()->debe_cambiar_password);
    }

    public function test_con_contrasena_temporal_solo_puede_entrar_a_mi_cuenta(): void
    {
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->conPasswordTemporal()->create();

        $this->actingAs($jefe)->get('/')->assertRedirect(route('profile.edit'));
        $this->actingAs($jefe)->get('/perfil')->assertOk();
    }

    public function test_el_admin_con_contrasena_temporal_tampoco_entra_a_la_administracion(): void
    {
        $admin = User::factory()->admin()->conPasswordTemporal()->create();

        $this->actingAs($admin)->get('/admin/usuarios')->assertRedirect(route('profile.edit'));
    }

    public function test_al_cambiar_la_contrasena_temporal_sigue_al_panel(): void
    {
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->conPasswordTemporal()->create();

        $response = $this->actingAs($jefe)->from('/perfil')->put('/password', [
            'current_password' => 'password',
            'password' => 'nueva-contrasena',
            'password_confirmation' => 'nueva-contrasena',
        ]);

        $response->assertSessionHasNoErrors()->assertRedirect(route('dashboard'));
        $jefe->refresh();
        $this->assertFalse($jefe->debe_cambiar_password);
        $this->assertTrue(Hash::check('nueva-contrasena', $jefe->password));
    }

    public function test_la_nueva_contrasena_debe_ser_distinta_de_la_temporal(): void
    {
        $jefe = User::factory()->jefeDe([self::INFORMATICA])->conPasswordTemporal()->create();

        $response = $this->actingAs($jefe)->from('/perfil')->put('/password', [
            'current_password' => 'password',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        $response->assertSessionHasErrors(['password' => 'La nueva contraseña debe ser distinta de la actual.']);
        $this->assertTrue($jefe->refresh()->debe_cambiar_password);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\Equipo;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TokenCsrfVencidoTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Laravel no verifica el token CSRF en las pruebas: se activa para simular una petición vencida.
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->app->singleton(ValidateCsrfToken::class, fn ($app) => new class($app, $app['encrypter']) extends ValidateCsrfToken
        {
            protected function runningUnitTests(): bool
            {
                return false;
            }
        });
    }

    public function test_cerrar_sesion_con_un_token_vencido_lleva_al_login(): void
    {
        $usuario = User::factory()->jefeDe([4])->create();

        $response = $this->actingAs($usuario)
            ->withSession(['_token' => 'token-actual'])
            ->post('/logout', ['_token' => 'token-de-un-clic-anterior']);

        $response->assertRedirect(route('login'));
    }

    public function test_otro_formulario_con_token_vencido_vuelve_a_la_pagina_con_un_aviso(): void
    {
        $admin = User::factory()->admin()->create();

        $response = $this->actingAs($admin)
            ->withSession(['_token' => 'token-actual'])
            ->from('/admin/equipos')
            ->put('/admin/equipos/2', ['nombre' => 'Mantenimiento', '_token' => 'token-vencido']);

        $response->assertRedirect('/admin/equipos')
            ->assertSessionHas('mensaje', 'La página expiró. Vuelve a intentarlo.');
        $this->assertSame('Ticketera 2', Equipo::find(2)->nombre);
    }
}

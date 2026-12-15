<?php

namespace Tests\Feature;

use App\Models\User;
use App\Models\UserSession;

/** Interfaz web (Blade + Livewire): ingreso, sesión, permisos por módulo y cierre. */
class WebTest extends ObraliaTestCase
{
    public function test_login_session_permissions_and_logout(): void
    {
        $this->withoutVite();
        $a = $this->company('A');
        $this->user('ana@test.local', [$a->id => [false, ['PRC_INPUTS' => 'VIEWER']]]);

        $this->get('/')->assertRedirect('/ingresar');
        $this->get('/ingresar')->assertOk()->assertSee('Ingresar');
        $this->post('/ingresar', ['email' => 'ana@test.local', 'password' => 'mala'])->assertSessionHasErrors('email');

        $this->webLogin('ana@test.local');
        $this->get('/ingresar')->assertRedirect('/');
        // Sin tablero: el inicio lleva al primer módulo con acceso.
        $this->get('/')->assertRedirect('/precios/insumos');
        $this->get('/precios/insumos')->assertOk()->assertSee('Empresa A')->assertSee('Insumos');
        $this->app->forgetScopedInstances();
        $this->get('/seguridad/usuarios')->assertForbidden()->assertSee('Sin acceso');
        $this->app->forgetScopedInstances();
        $this->get('/mi-cuenta')->assertOk()->assertSee('ana@test.local');

        // Cerrar todas las sesiones desde otro cliente también cierra la web.
        $s = UserSession::whereNull('revoked_at')->first();
        $s->forceFill(['revoked_at' => now(), 'revoke_reason' => 'TEST'])->save();
        $this->app->forgetScopedInstances();
        $this->get('/precios/insumos')->assertRedirect('/ingresar');

        $this->webLogin('ana@test.local');
        $this->post('/salir')->assertRedirect('/ingresar');
        $this->assertSame(0, UserSession::whereNull('revoked_at')->count());
        $this->app->forgetScopedInstances();
        $this->get('/mi-cuenta')->assertRedirect('/ingresar');
    }

    public function test_must_change_password_and_idle(): void
    {
        $this->withoutVite();
        $a = $this->company('A');
        $u = $this->user('ana@test.local', [$a->id => [true, []]]);
        $u->forceFill(['must_change_password' => true])->save();

        $this->webLogin('ana@test.local');
        $this->app->forgetScopedInstances();
        $this->get('/mi-cuenta')->assertRedirect('/cambiar-clave');
        $this->post('/cambiar-clave', ['currentPassword' => 'mala', 'newPassword' => 'Otra*Clave2026x', 'newPassword_confirmation' => 'Otra*Clave2026x'])
            ->assertSessionHasErrors('currentPassword');
        $this->app->forgetScopedInstances();
        $this->post('/cambiar-clave', ['currentPassword' => self::PASS, 'newPassword' => 'Otra*Clave2026x', 'newPassword_confirmation' => 'Otra*Clave2026x'])
            ->assertRedirect('/');
        $this->assertFalse((bool) User::find($u->id)->must_change_password);
        $this->app->forgetScopedInstances();
        $this->get('/mi-cuenta')->assertOk();

        // Inactividad: 30 minutos sin uso cierran la sesión.
        $this->travel(31)->minutes();
        $this->app->forgetScopedInstances();
        $this->get('/mi-cuenta')->assertRedirect('/ingresar');
        $this->assertSame('IDLE_TIMEOUT', UserSession::latest('created_at')->first()->revoke_reason);
    }
}

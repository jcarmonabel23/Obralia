<?php

namespace Tests\Feature;

use App\Livewire\Admin;
use App\Livewire\Settings;
use App\Models\ExchangeRate;
use App\Models\Role;
use App\Models\User;
use Livewire\Livewire;

/** Interfaz web, fase 12.2: seguridad y parámetros sobre las mismas acciones de la API. */
class WebAdminTest extends ObraliaTestCase
{
    public function test_security_screens(): void
    {
        $a = $this->company('A');
        $this->user('root@test.local', [$a->id => [true, []]], true);
        $this->webAs('root@test.local', '/seguridad/roles');

        // Roles: alta, edición, error de validación junto al campo, baja.
        Livewire::test(Admin\Roles::class)->call('create')
            ->set('form.code', 'rev')->set('form.name', 'Revisor')->set('form.permissions', ['access', 'view'])
            ->call('save')->assertHasNoErrors()->assertSee('REV');
        $role = Role::where('code', 'REV')->firstOrFail();
        Livewire::test(Admin\Roles::class)->call('edit', $role->id)->set('form.name', '')->call('save')->assertHasErrors('form.name');
        Livewire::test(Admin\Roles::class)->call('edit', $role->id)->set('form.name', 'Revisor técnico')->call('save')->assertHasNoErrors();
        $this->assertSame('Revisor técnico', $role->fresh()->name);
        Livewire::test(Admin\Roles::class)->call('delete', $role->id);
        $this->assertNull(Role::find($role->id));

        // Usuarios: alta, permisos por módulo (rol + permiso extra) y datos.
        $c = Livewire::test(Admin\Users::class)->call('startCreate')
            ->set('new.name', 'Bea')->set('new.email', 'bea@test.local')->call('create')->assertHasNoErrors();
        $bea = User::where('email', 'bea@test.local')->firstOrFail();
        $c->assertSet('sel', $bea->id);
        $viewer = Role::where('code', 'VIEWER')->value('id');
        $c->set('assign.PRC_INPUTS', ['roleIds' => [$viewer], 'permissions' => ['view', 'edit']])->call('savePermissions');
        $um = \App\Models\UserModule::where('user_id', $bea->id)->where('module_code', 'PRC_INPUTS')->firstOrFail();
        $this->assertSame([$viewer], $um->role_ids);
        $this->assertSame(['edit'], array_values($um->permissions)); // "view" ya viene del rol
        $c->set('form.position', 'Analista')->call('saveProfile')->assertHasNoErrors();
        $this->assertSame('Analista', $bea->fresh()->position);

        // Módulos y auditoría.
        $mod = \App\Models\Module::where('code', 'PRC_UNITS')->firstOrFail();
        Livewire::test(Admin\Modules::class)->call('patch', $mod->id, 'offline_message', 'En revisión');
        $this->assertSame('En revisión', $mod->fresh()->offline_message);
        Livewire::test(Admin\Audit::class)->assertSee('roles')->set('tab', 'access')->assertSee('LOGIN_OK');
        Livewire::test(Admin\Companies::class)->assertSee('Empresa A');
    }

    public function test_settings_screens_and_rate_segregation(): void
    {
        $a = $this->company('A');
        $this->user('ana@test.local', [$a->id => [true, []]]);
        $this->user('root@test.local', [$a->id => [true, []]], true);
        $this->webAs('ana@test.local', '/parametros/generales');

        Livewire::test(Settings\CompanyProfile::class)->set('form.phone', '0212-5550000')->call('save')->assertHasNoErrors();
        $this->assertSame('0212-5550000', $a->fresh()->phone);
        Livewire::test(Settings\CompanyProfile::class)->set('form.name', '')->call('save')->assertHasErrors('form.name');

        Livewire::test(Settings\Parameters::class)->set('vals.budget__admin_pct', 14)->call('save')->assertHasNoErrors();
        Livewire::test(Settings\Parameters::class)->assertSet('vals.budget__admin_pct', 14)
            ->set('vals.budget__admin_pct', -5)->call('save')->assertHasErrors('vals.budget__admin_pct');

        Livewire::test(Settings\Bonuses::class)->call('create')->set('form.code', 'tr')->set('form.name', 'Transporte')
            ->set('form.amount', '2.5')->call('save')->assertHasNoErrors()->assertSee('TR');

        // Tasa manual: la registra un usuario y la aprueba otro (el mismo no puede).
        $this->app->forgetScopedInstances();
        $this->webAs('root@test.local', '/parametros/tasas');
        Livewire::test(Settings\Rates::class)->call('openManual')->set('new.rate', '512.5')->call('saveManual')->assertHasNoErrors();
        $rate = ExchangeRate::where('rate', '512.5')->firstOrFail();
        $this->assertSame('PENDING', $rate->status);
        Livewire::test(Settings\Rates::class)->call('act', $rate->id, 'approve');
        $this->assertSame('PENDING', $rate->fresh()->status);
    }
}

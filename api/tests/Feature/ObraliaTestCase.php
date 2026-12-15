<?php

namespace Tests\Feature;

use App\Mail\OtpMail;
use App\Models\Company;
use App\Models\Role;
use App\Models\User;
use App\Models\UserCompany;
use App\Models\UserModule;
use App\Services\Companies\CompanyInitializer;
use Database\Seeders\CatalogSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

abstract class ObraliaTestCase extends TestCase
{
    use RefreshDatabase;

    protected bool $seed = true;

    protected string $seeder = CatalogSeeder::class;

    protected const PASS = 'Clave*Prueba2026';

    protected function company(string $code): Company
    {
        $c = Company::create(['code' => $code, 'name' => "Empresa {$code}", 'legal_name' => "Empresa {$code}, C.A.", 'rif' => sprintf('J-%08d-%d', crc32($code) % 100000000, strlen($code) % 10)]);
        app(CompanyInitializer::class)->init($c);

        return $c;
    }

    /** @param array<string, array{0: bool, 1: array<string,string>}> $memberships empresaId => [esAdmin, [módulo => rol]] */
    protected function user(string $email, array $memberships = [], bool $platform = false): User
    {
        $u = User::create(['name' => $email, 'email' => $email, 'password' => self::PASS, 'is_platform_admin' => $platform,
            'must_change_password' => false, 'password_changed_at' => now()]);
        $first = true;
        foreach ($memberships as $cid => [$admin, $modules]) {
            UserCompany::create(['user_id' => $u->id, 'company_id' => $cid, 'is_company_admin' => $admin, 'is_default' => $first]);
            $first = false;
            foreach ($modules as $module => $role) {
                UserModule::create(['user_id' => $u->id, 'company_id' => $cid, 'module_code' => $module,
                    'role_ids' => [Role::where('code', $role)->value('id')], 'permissions' => []]);
            }
        }

        return $u;
    }

    /** Login completo (contraseña + OTP). Devuelve el cuerpo de la sesión. */
    protected function login(string $email, string $password = self::PASS): array
    {
        Mail::fake();
        $r = $this->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password])->assertOk();
        $code = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });

        return $this->postJson('/api/v1/auth/otp/verify', ['challenge' => $r->json('challenge'), 'code' => $code, 'returnRefreshToken' => true])->assertOk()->json();
    }

    protected function as(array $session, ?string $companyId = null): static
    {
        $this->app->forgetScopedInstances();

        return $this->withHeaders(array_filter([
            'Authorization' => 'Bearer '.$session['accessToken'],
            'X-Company-Id' => $companyId ?? $session['activeCompany']['id'] ?? null,
        ]));
    }

    /** Ingreso por la interfaz web (formularios + OTP). Deja la sesión de Laravel abierta en el cliente de pruebas. */
    protected function webLogin(string $email, string $password = self::PASS): static
    {
        Mail::fake();
        $this->post('/ingresar', ['email' => $email, 'password' => $password])->assertRedirect('/ingresar');
        $code = null;
        Mail::assertSent(OtpMail::class, function (OtpMail $m) use (&$code) {
            $code = $m->code;

            return true;
        });
        $this->post('/ingresar/codigo', ['code' => $code])->assertRedirect();
        $this->app->forgetScopedInstances();

        return $this;
    }

    /** Ingreso web y contexto listo para probar componentes Livewire con Livewire::test(). */
    protected function webAs(string $email, string $page = '/mi-cuenta'): static
    {
        $this->withoutVite();
        $this->webLogin($email);
        $this->get($page)->assertOk();

        return $this;
    }
}

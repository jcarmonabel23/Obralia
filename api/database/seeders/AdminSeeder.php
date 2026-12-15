<?php

namespace Database\Seeders;

use App\Models\Company;
use App\Models\User;
use App\Models\UserCompany;
use App\Services\Companies\CompanyInitializer;
use Illuminate\Database\Seeder;

/** Administrador de plataforma inicial (ADMIN_EMAIL / ADMIN_INITIAL_PASSWORD) y empresa base si no hay ninguna. */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = mb_strtolower(config('obralia.admin.email'));
        $password = config('obralia.admin.initial_password');
        $admin = User::whereRaw('lower(email) = ?', [$email])->first();
        if (! $admin) {
            if (! $password) {
                $this->command?->warn('ADMIN_INITIAL_PASSWORD no está definido: no se crea el administrador.');

                return;
            }
            $admin = User::create([
                'name' => 'Administrador Obralia', 'email' => $email, 'password' => $password, 'position' => 'Administrador de la plataforma',
                'is_platform_admin' => true, 'must_change_password' => true, 'password_changed_at' => now(),
            ]);
            $this->command?->info("Administrador creado: {$email} (debe cambiar la contraseña al ingresar).");
        }
        if (! Company::exists()) {
            $c = Company::create(['code' => 'PRINCIPAL', 'name' => 'Mi constructora', 'legal_name' => 'Mi constructora, C.A.', 'rif' => 'J-00000000-0']);
            app(CompanyInitializer::class)->init($c, $admin->id);
        }
        foreach (Company::all() as $c) {
            UserCompany::firstOrCreate(['user_id' => $admin->id, 'company_id' => $c->id], ['is_company_admin' => true, 'is_default' => ! UserCompany::where('user_id', $admin->id)->exists()]);
        }
    }
}

<?php

namespace App\Console\Commands;

use Database\Seeders\AdminSeeder;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\DemoSeeder;
use Illuminate\Console\Command;

/** Catálogos del sistema + administrador inicial (idempotente). Con --demo agrega empresas y usuarios de prueba. */
class Install extends Command
{
    protected $signature = 'obralia:install {--demo : Carga empresas, usuarios y bases de precios de prueba}';

    protected $description = 'Instala o actualiza los catálogos de Obralia y el administrador inicial';

    public function handle(): int
    {
        $this->call('db:seed', ['--class' => CatalogSeeder::class, '--force' => true]);
        if ($this->option('demo')) {
            $this->call('db:seed', ['--class' => DemoSeeder::class, '--force' => true]);
        }
        $this->call('db:seed', ['--class' => AdminSeeder::class, '--force' => true]);

        return self::SUCCESS;
    }
}

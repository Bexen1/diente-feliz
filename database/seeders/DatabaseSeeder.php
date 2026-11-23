<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call([
            RolSeeder::class,
            ClinicaSeeder::class,
            UsuarioSeeder::class,
            PacienteSeeder::class,
        ]);

        if (! app()->environment('testing')) {
            $this->call([DemoSeeder::class, AgendaFinDeAnoSeeder::class]);
        }
    }
}

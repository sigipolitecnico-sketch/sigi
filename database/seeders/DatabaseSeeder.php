<?php

namespace Database\Seeders;

use App\Modules\Administracion\Database\Seeders\GradosSeeder;
use App\Modules\Administracion\Database\Seeders\RolesPermisosSeeder;
use App\Modules\Administracion\Database\Seeders\TalleresSeeder;
use App\Modules\Administracion\Database\Seeders\UsuarioDesarrolloSeeder;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // El catálogo de talleres se siembra en todos los entornos (real fuera de testing),
        // para que una instalación sin los archivos del SIAGIE no quede sin talleres.
        $this->call([
            GradosSeeder::class,
            TalleresSeeder::class,
        ]);

        $this->call([
            RolesPermisosSeeder::class,
            UsuarioDesarrolloSeeder::class, // se omite solo si no es local/testing
        ]);
    }
}

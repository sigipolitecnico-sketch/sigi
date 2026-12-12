<?php

namespace Database\Seeders;

use App\Modules\Administracion\Database\Seeders\EstructuraYUsuariosDemoSeeder;
use App\Modules\GestionPersonal\Database\Seeders\PersonalDemoSeeder;
use App\Modules\GestionTalleres\Database\Seeders\TalleresYPagosDemoSeeder;
use App\Modules\OficinaMatricula\Database\Seeders\MatriculaYDerivacionesDemoSeeder;
use Illuminate\Database\Seeder;

/**
 * Pobla la base de datos local con un volumen amplio y realista de registros
 * interconectados en los modulos de las Fases 1 a 6 para pruebas integrales.
 * Nunca se ejecuta fuera del entorno 'local' y respeta cero borrado fisico.
 */
class DatosDemostracionSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            $this->command?->warn('DatosDemostracionSeeder omitido: solo se ejecuta en entorno local.');

            return;
        }

        $this->call([
            DatabaseSeeder::class,
            PersonalDemoSeeder::class,
            EstructuraYUsuariosDemoSeeder::class,
            MatriculaYDerivacionesDemoSeeder::class,
            TalleresYPagosDemoSeeder::class,
        ]);
    }
}

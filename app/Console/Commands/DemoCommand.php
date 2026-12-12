<?php

namespace App\Console\Commands;

use App\Modules\Administracion\Database\Seeders\EstructuraYUsuariosDemoSeeder;
use App\Modules\Administracion\Database\Seeders\TalleresSeeder;
use App\Modules\GestionPersonal\Database\Seeders\PersonalDemoSeeder;
use App\Modules\GestionTalleres\Database\Seeders\TalleresYPagosDemoSeeder;
use App\Modules\OficinaMatricula\Database\Seeders\MatriculaYDerivacionesDemoSeeder;
use Illuminate\Console\Command;

/**
 * Carga datos de demostración en los 5 módulos, en el orden correcto.
 *
 * Antes había que ejecutar 6 seeders a mano y en orden; si faltaba el catálogo de
 * talleres, el de Talleres y Pagos no creaba nada sin avisar. Solo funciona en local.
 */
final class DemoCommand extends Command
{
    protected $signature = 'sigi:demo {--fresh : Borra la base local y la reconstruye desde cero antes de cargar la demo}';

    protected $description = 'Carga datos de demostración en todos los módulos (solo entornos local y testing)';

    public function handle(): int
    {
        // Excepción escrita en AGENTS.md: solo local/testing; en producción se niega.
        if (! app()->environment(['local', 'testing'])) {
            $this->error('sigi:demo solo puede ejecutarse con APP_ENV=local o testing; nunca en producción.');

            return self::FAILURE;
        }

        if ($this->option('fresh')) {
            $this->call('migrate:fresh', ['--seed' => true, '--force' => true]);
        }

        $pasos = [
            'Catálogo de talleres' => TalleresSeeder::class,
            // Personal va antes: las cuentas de usuario se vinculan a fichas de personal existentes.
            'Personal' => PersonalDemoSeeder::class,
            'Años, estructura y usuarios' => EstructuraYUsuariosDemoSeeder::class,
            'Matrículas y derivaciones' => MatriculaYDerivacionesDemoSeeder::class,
            'Talleres y pagos' => TalleresYPagosDemoSeeder::class,
        ];

        foreach ($pasos as $nombre => $seeder) {
            $this->components->task($nombre, fn () => $this->callSilent('db:seed', ['--class' => $seeder, '--force' => true]) === 0);
        }

        $this->newLine();
        $this->info('Demo lista. Ingrese con usuario "admin" y contraseña "admin".');

        return self::SUCCESS;
    }
}

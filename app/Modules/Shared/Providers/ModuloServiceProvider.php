<?php

namespace App\Modules\Shared\Providers;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Base de los providers de cada modulo:
 *  - Carga migraciones de Database/Migrations
 *  - Carga rutas web de Routes/web.php (bajo middleware 'web') si existe
 *  - Registra vistas/plantillas PDF de Resources/views con namespace snake_case
 *    (ej. 'oficina_matricula::pdf.nomina', 'gestion_talleres::pdf.nomina')
 */
abstract class ModuloServiceProvider extends ServiceProvider
{
    /** Carpeta raiz del modulo (la que contiene Database/, Routes/, etc.). */
    abstract protected function rutaBase(): string;

    public function boot(): void
    {
        $base = $this->rutaBase();

        $migraciones = $base.'/Database/Migrations';
        if (is_dir($migraciones)) {
            $this->loadMigrationsFrom($migraciones);
        }

        $rutasWeb = $base.'/Routes/web.php';
        if (is_file($rutasWeb)) {
            Route::middleware('web')->group($rutasWeb);
        }

        $vistas = $base.'/Resources/views';
        if (is_dir($vistas)) {
            $namespace = Str::snake(basename($base));
            $this->loadViewsFrom($vistas, $namespace);
        }
    }
}

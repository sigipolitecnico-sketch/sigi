<?php

use App\Modules\Administracion\Database\Seeders\RolesPermisosSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Nuevo permiso talleres.pagos.devolver (solo Subdirectora): re-aplica Permisos::MATRIZ.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable(config('permission.table_names.roles', 'roles')) && DB::table(config('permission.table_names.roles', 'roles'))->exists()) {
            (new RolesPermisosSeeder)->run();
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás.
    }
};

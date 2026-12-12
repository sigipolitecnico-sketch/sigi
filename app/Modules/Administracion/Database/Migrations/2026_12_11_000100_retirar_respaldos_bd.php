<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * SIGI ya no hace respaldos de la base de datos (decisión de la usuaria, dic. 2026).
 *  - Quita los permisos administracion.respaldos.* del catálogo de Spatie (tablas del paquete).
 *  - Elimina la tabla respaldos_bd SOLO si está vacía: si tuviera filas, se conserva sin uso
 *    para no borrar datos (regla de cero borrado físico de AGENTS.md).
 */
return new class extends Migration
{
    public function up(): void
    {
        $tablaPermisos = config('permission.table_names.permissions', 'permissions');
        if (Schema::hasTable($tablaPermisos)) {
            DB::table($tablaPermisos)->whereIn('name', ['administracion.respaldos.ver', 'administracion.respaldos.descargar'])->delete();
            app(PermissionRegistrar::class)->forgetCachedPermissions();
        }

        if (! Schema::hasTable('respaldos_bd')) {
            return;
        }

        if (DB::table('respaldos_bd')->exists()) {
            Log::warning('respaldos_bd tiene registros históricos: se conserva la tabla sin uso (cero borrado físico).');

            return;
        }

        Schema::drop('respaldos_bd');
    }

    public function down(): void
    {
        // Sin vuelta atrás: la función de respaldos fue retirada de SIGI.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\PermissionRegistrar;

/**
 * Bienes Patrimoniales salió de SIGI y ahora es un sistema aparte (dic. 2026).
 *  - Cierra en historial_roles_usuario las asignaciones vigentes del rol auxiliar_bienes (nunca se borran).
 *  - Quita el rol y los permisos bienes.* y talleres.bienes.supervisar del catálogo de Spatie
 *    (tablas pivote del paquete: única excepción técnica de borrado según AGENTS.md).
 *  - Si una cuenta queda sin roles vigentes, se bloquea con motivo 'sin_roles' (regla de AGENTS.md).
 */
return new class extends Migration
{
    private const ROL = 'auxiliar_bienes';

    public function up(): void
    {
        $tablaRoles = config('permission.table_names.roles', 'roles');
        $tablaPermisos = config('permission.table_names.permissions', 'permissions');
        $tablaModeloRol = config('permission.table_names.model_has_roles', 'model_has_roles');

        if (Schema::hasTable('historial_roles_usuario')) {
            DB::table('historial_roles_usuario')
                ->where('rol', self::ROL)
                ->whereNull('fecha_fin')
                ->update([
                    'fecha_fin' => now(),
                    'motivo_retiro' => 'Bienes Patrimoniales pasó a ser un sistema aparte',
                    'updated_at' => now(),
                ]);
        }

        if (Schema::hasTable($tablaRoles)) {
            $rolId = DB::table($tablaRoles)->where('name', self::ROL)->value('id');
            if ($rolId !== null) {
                $usuarios = DB::table($tablaModeloRol)->where('role_id', $rolId)->pluck('model_id')->all();
                DB::table($tablaModeloRol)->where('role_id', $rolId)->delete();
                DB::table(config('permission.table_names.role_has_permissions', 'role_has_permissions'))->where('role_id', $rolId)->delete();
                DB::table($tablaRoles)->where('id', $rolId)->delete();

                foreach ($usuarios as $usuarioId) {
                    $tieneOtros = DB::table($tablaModeloRol)->where('model_id', $usuarioId)->exists();
                    if (! $tieneOtros) {
                        DB::table('usuarios')->where('id', $usuarioId)->whereNull('bloqueado_en')->update([
                            'bloqueado_en' => now(),
                            'motivo_bloqueo' => 'sin_roles',
                            'updated_at' => now(),
                        ]);
                    }
                }
            }
        }

        if (Schema::hasTable($tablaPermisos)) {
            $ids = DB::table($tablaPermisos)
                ->where(fn ($q) => $q->where('name', 'like', 'bienes.%')->orWhere('name', 'talleres.bienes.supervisar'))
                ->pluck('id');
            DB::table(config('permission.table_names.role_has_permissions', 'role_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table(config('permission.table_names.model_has_permissions', 'model_has_permissions'))->whereIn('permission_id', $ids)->delete();
            DB::table($tablaPermisos)->whereIn('id', $ids)->delete();
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        // Sin vuelta atrás: Bienes Patrimoniales ahora es un sistema aparte.
    }
};

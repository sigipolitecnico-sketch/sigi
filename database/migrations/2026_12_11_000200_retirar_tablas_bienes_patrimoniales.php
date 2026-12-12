<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Bienes Patrimoniales salió de SIGI (dic. 2026): ahora es un sistema local aparte con su propia
 * base de datos. El módulo ya no existe en SIGI, por eso esta migración vive aquí.
 *
 * Regla de cero borrado (AGENTS.md): las tablas se eliminan SOLO si TODAS están vacías. Si alguna
 * tiene filas, se conservan todas sin uso (ningún código de SIGI las lee ni escribe).
 */
return new class extends Migration
{
    /** En orden: primero las que dependen de otras. */
    private const TABLAS = ['sesion_inventario_items', 'sesiones_inventario', 'bienes_historial', 'bienes', 'ubicaciones'];

    public function up(): void
    {
        $existentes = array_values(array_filter(self::TABLAS, fn (string $t) => Schema::hasTable($t)));
        if ($existentes === []) {
            return;
        }

        foreach ($existentes as $tabla) {
            if (DB::table($tabla)->exists()) {
                Log::warning("Bienes Patrimoniales: la tabla {$tabla} tiene registros; se conservan todas las tablas de Bienes sin uso (cero borrado físico).");

                return;
            }
        }

        foreach ($existentes as $tabla) {
            Schema::drop($tabla);
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás: Bienes Patrimoniales ahora es un sistema aparte.
    }
};

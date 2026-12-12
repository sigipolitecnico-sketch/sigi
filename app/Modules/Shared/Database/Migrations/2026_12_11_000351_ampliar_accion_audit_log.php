<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Amplía audit_log.accion de 30 a 80 caracteres.
 *
 * Acciones como "reactivar_estudiante_desde_salidas_taller" (41) superaban el límite y
 * la auditoría se truncaba en silencio. El cambio es solo de tipo (DDL), no toca filas.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE "audit_log" ALTER COLUMN "accion" TYPE varchar(80)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE "audit_log" ALTER COLUMN "accion" TYPE varchar(30) USING left("accion", 30)');
    }
};

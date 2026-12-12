<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Anulación (sin borrar) de cuotas de años anteriores registradas por error: estado 'anulado' + quién, cuándo y por qué.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_estudiante', function (Blueprint $t) {
            $t->timestamp('anulado_en')->nullable();
            $t->foreignId('anulado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->text('motivo_anulacion')->nullable();
        });

        DB::statement('ALTER TABLE pagos_estudiante DROP CONSTRAINT ck_pagos_estudiante_estado');
        DB::statement("ALTER TABLE pagos_estudiante ADD CONSTRAINT ck_pagos_estudiante_estado CHECK (estado IN ('deuda', 'parcial', 'pagado', 'transferido', 'anulado'))");
        // Solo se anulan cuotas de años anteriores, y siempre con motivo
        DB::statement("ALTER TABLE pagos_estudiante ADD CONSTRAINT ck_pagos_estudiante_anulacion CHECK (estado <> 'anulado' OR (es_pago_anio_anterior = true AND anulado_en IS NOT NULL AND length(btrim(coalesce(motivo_anulacion, ''))) > 0))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pagos_estudiante DROP CONSTRAINT IF EXISTS ck_pagos_estudiante_anulacion');
        DB::statement('ALTER TABLE pagos_estudiante DROP CONSTRAINT ck_pagos_estudiante_estado');
        DB::statement("ALTER TABLE pagos_estudiante ADD CONSTRAINT ck_pagos_estudiante_estado CHECK (estado IN ('deuda', 'parcial', 'pagado', 'transferido'))");
        Schema::table('pagos_estudiante', function (Blueprint $t) {
            $t->dropConstrainedForeignId('anulado_por');
            $t->dropColumn(['anulado_en', 'motivo_anulacion']);
        });
    }
};

<?php

use App\Modules\Shared\Database\Support\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Permitir taller opcional (NULL = "Sin taller registrado") en inscripciones_taller para Trasladados/Retirados
        DB::statement('ALTER TABLE "inscripciones_taller" ALTER COLUMN "taller_id" DROP NOT NULL');

        // 2. Conceptos de pago se asignan unicamente por Taller + Grado (limpiar seccion_ids heredados)
        DB::statement('UPDATE "conceptos_pago" SET "seccion_ids" = NULL WHERE "seccion_ids" IS NOT NULL');

        // 3. Permitir pagos individuales puntuales de anios anteriores sin abrir otro anio ni crear conceptos masivos
        DB::statement('ALTER TABLE "pagos_estudiante" ALTER COLUMN "inscripcion_id" DROP NOT NULL');
        DB::statement('ALTER TABLE "pagos_estudiante" ALTER COLUMN "concepto_pago_id" DROP NOT NULL');

        Schema::table('pagos_estudiante', function (Blueprint $t) {
            $t->boolean('es_pago_anio_anterior')->default(false)->after('concepto_pago_id');
            $t->foreignId('estudiante_id')->nullable()->after('es_pago_anio_anterior')->constrained('estudiantes')->restrictOnDelete();
            $t->foreignId('anio_recaudacion_id')->nullable()->after('estudiante_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->unsignedSmallInteger('anio_correspondiente')->nullable()->after('anio_recaudacion_id');
            $t->foreignId('grado_correspondiente_id')->nullable()->after('anio_correspondiente')->constrained('grados')->restrictOnDelete();
            $t->foreignId('taller_correspondiente_id')->nullable()->after('grado_correspondiente_id')->constrained('talleres')->restrictOnDelete();
            $t->string('concepto_libre_nombre', 120)->nullable()->after('taller_correspondiente_id');

            $t->index(['es_pago_anio_anterior', 'anio_recaudacion_id'], 'idx_pagos_est_recaudacion_anterior');
            $t->index(['es_pago_anio_anterior', 'estudiante_id'], 'idx_pagos_est_hist_estudiante');
        });

        Restricciones::check(
            'pagos_estudiante',
            'origen_pago_coherente',
            '(es_pago_anio_anterior = false AND inscripcion_id IS NOT NULL AND concepto_pago_id IS NOT NULL) '
            .'OR (es_pago_anio_anterior = true AND estudiante_id IS NOT NULL AND anio_recaudacion_id IS NOT NULL '
            .'AND anio_correspondiente IS NOT NULL AND anio_correspondiente >= 1990 '
            .'AND grado_correspondiente_id IS NOT NULL '
            .'AND concepto_libre_nombre IS NOT NULL AND length(btrim(concepto_libre_nombre)) > 0)',
        );
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE "pagos_estudiante" DROP CONSTRAINT IF EXISTS "ck_pagos_estudiante_origen_pago_coherente"');

        Schema::table('pagos_estudiante', function (Blueprint $t) {
            $t->dropIndex('idx_pagos_est_recaudacion_anterior');
            $t->dropIndex('idx_pagos_est_hist_estudiante');
            $t->dropConstrainedForeignId('taller_correspondiente_id');
            $t->dropConstrainedForeignId('grado_correspondiente_id');
            $t->dropConstrainedForeignId('anio_recaudacion_id');
            $t->dropConstrainedForeignId('estudiante_id');
            $t->dropColumn(['es_pago_anio_anterior', 'anio_correspondiente', 'concepto_libre_nombre']);
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('conceptos_pago', function (Blueprint $t) {
            $t->jsonb('grado_ids')->nullable()->after('taller_id');
            $t->jsonb('seccion_ids')->nullable()->after('grado_ids');
        });

        // Permite crear conceptos con el mismo nombre para distintos grados/secciones (ej. 1ro vs 5to).
        DB::statement('ALTER TABLE conceptos_pago DROP CONSTRAINT IF EXISTS conceptos_pago_anio_escolar_id_taller_id_nombre_unique');

        // Permite registrar pagos dejando la fecha del voucher opcional (solo monto es obligatorio).
        DB::statement('ALTER TABLE pagos_estudiante DROP CONSTRAINT IF EXISTS ck_pagos_estudiante_pagado_con_fecha');
    }

    public function down(): void
    {
        Schema::table('conceptos_pago', function (Blueprint $t) {
            $t->dropColumn(['grado_ids', 'seccion_ids']);
        });
    }
};

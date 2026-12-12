<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pagos de años anteriores: la Subdirectora decide si cada uno cuenta en las estadísticas
 * (Total recaudado) del año en que se registró. Los pagos existentes quedan contando (como hasta hoy).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pagos_estudiante', function (Blueprint $t) {
            $t->boolean('cuenta_en_estadisticas')->default(true)->after('es_pago_anio_anterior');
        });
    }

    public function down(): void
    {
        Schema::table('pagos_estudiante', function (Blueprint $t) {
            $t->dropColumn('cuenta_en_estadisticas');
        });
    }
};

<?php

use App\Modules\Shared\Database\Support\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE pagos_estudiante DROP CONSTRAINT IF EXISTS ck_pagos_estudiante_estado');
        Restricciones::check('pagos_estudiante', 'estado', "estado IN ('deuda','parcial','pagado','transferido')");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE pagos_estudiante DROP CONSTRAINT IF EXISTS ck_pagos_estudiante_estado');
        Restricciones::check('pagos_estudiante', 'estado', "estado IN ('deuda','pagado','transferido')");
    }
};

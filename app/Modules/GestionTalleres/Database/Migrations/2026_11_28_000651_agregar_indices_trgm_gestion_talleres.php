<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_pagos_estudiante_trgm_voucher_numero" ON "pagos_estudiante" USING gin ("voucher_numero" gin_trgm_ops) WHERE "voucher_numero" IS NOT NULL',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS "idx_pagos_estudiante_trgm_voucher_numero"');
    }
};

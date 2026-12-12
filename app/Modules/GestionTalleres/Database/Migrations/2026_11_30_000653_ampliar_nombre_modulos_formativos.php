<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE "modulos_formativos" ALTER COLUMN "nombre" TYPE VARCHAR(500)');

        // Si algún módulo importado desde SIAGIE quedó truncado a 150 caracteres con el texto completo en descripción, restaurarlo.
        DB::statement(<<<'SQL'
            UPDATE "modulos_formativos"
            SET "nombre" = "descripcion",
                "descripcion" = NULL
            WHERE CHAR_LENGTH("nombre") = 150
              AND "descripcion" IS NOT NULL
              AND CHAR_LENGTH("descripcion") <= 500
              AND LEFT("descripcion", 150) = "nombre"
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE "modulos_formativos" ALTER COLUMN "nombre" TYPE VARCHAR(150) USING LEFT("nombre", 150)');
    }
};

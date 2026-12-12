<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        DB::statement('CREATE INDEX IF NOT EXISTS "idx_personal_trgm_dni" ON "personal" USING gin (("dni"::text) gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_personal_trgm_apellido_paterno" ON "personal" USING gin ("apellido_paterno" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_personal_trgm_apellido_materno" ON "personal" USING gin ("apellido_materno" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_personal_trgm_nombres" ON "personal" USING gin ("nombres" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_personal_trgm_cargo" ON "personal" USING gin ("cargo" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_personal_trgm_especialidad" ON "personal" USING gin ("especialidad" gin_trgm_ops)');

        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_personal_trgm_nombre_completo" ON "personal" USING gin ((COALESCE("apellido_paterno", \'\') || \' \' || COALESCE("apellido_materno", \'\') || \' \' || COALESCE("nombres", \'\')) gin_trgm_ops)',
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_personal_trgm_nombres_apellidos" ON "personal" USING gin ((COALESCE("nombres", \'\') || \' \' || COALESCE("apellido_paterno", \'\') || \' \' || COALESCE("apellido_materno", \'\')) gin_trgm_ops)',
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_personal_trgm_paterno_nombres" ON "personal" USING gin ((COALESCE("apellido_paterno", \'\') || \' \' || COALESCE("nombres", \'\')) gin_trgm_ops)',
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_personal_trgm_nombres_paterno" ON "personal" USING gin ((COALESCE("nombres", \'\') || \' \' || COALESCE("apellido_paterno", \'\')) gin_trgm_ops)',
        );
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_nombres_paterno"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_paterno_nombres"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_nombres_apellidos"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_nombre_completo"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_especialidad"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_cargo"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_nombres"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_apellido_materno"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_apellido_paterno"');
        DB::statement('DROP INDEX IF EXISTS "idx_personal_trgm_dni"');
    }
};

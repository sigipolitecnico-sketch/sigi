<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        DB::statement('CREATE INDEX IF NOT EXISTS "idx_usuarios_trgm_usuario" ON "usuarios" USING gin ("usuario" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_talleres_trgm_codigo" ON "talleres" USING gin ("codigo" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_talleres_trgm_nombre" ON "talleres" USING gin ("nombre" gin_trgm_ops)');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS "idx_talleres_trgm_nombre"');
        DB::statement('DROP INDEX IF EXISTS "idx_talleres_trgm_codigo"');
        DB::statement('DROP INDEX IF EXISTS "idx_usuarios_trgm_usuario"');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        // Estudiantes
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_numero_documento" ON "estudiantes" USING gin ("numero_documento" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_codigo_siagie" ON "estudiantes" USING gin (("codigo_siagie"::text) gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_apellido_paterno" ON "estudiantes" USING gin ("apellido_paterno" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_apellido_materno" ON "estudiantes" USING gin ("apellido_materno" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_nombres" ON "estudiantes" USING gin ("nombres" gin_trgm_ops)');
        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_nombre_completo" ON "estudiantes" USING gin ((COALESCE("apellido_paterno", \'\') || \' \' || COALESCE("apellido_materno", \'\') || \' \' || COALESCE("nombres", \'\')) gin_trgm_ops)',
        );
        DB::statement(
            'CREATE INDEX IF NOT EXISTS "idx_estudiantes_trgm_paterno_nombres" ON "estudiantes" USING gin ((COALESCE("apellido_paterno", \'\') || \' \' || COALESCE("nombres", \'\')) gin_trgm_ops)',
        );

        // Apoderados
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_apoderados_trgm_numero_documento" ON "apoderados" USING gin ("numero_documento" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_apoderados_trgm_apellidos" ON "apoderados" USING gin ("apellidos" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_apoderados_trgm_nombres" ON "apoderados" USING gin ("nombres" gin_trgm_ops)');

        // Derivacion de documentos
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_trgm_documento" ON "derivacion_documentos" USING gin ("documento" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_trgm_tipo_documento" ON "derivacion_documentos" USING gin ("tipo_documento" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_trgm_asunto" ON "derivacion_documentos" USING gin ("asunto" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_trgm_destino" ON "derivacion_documentos" USING gin ("destino" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_trgm_interesado_texto" ON "derivacion_documentos" USING gin ("interesado_texto" gin_trgm_ops)');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_interesado_personal_id" ON "derivacion_documentos" ("interesado_personal_id")');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_interesado_apoderado_id" ON "derivacion_documentos" ("interesado_apoderado_id")');
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_derivaciones_anio_fecha_derivacion" ON "derivacion_documentos" ("anio_escolar_id", "fecha_derivacion")');

        // Matriculas
        DB::statement('CREATE INDEX IF NOT EXISTS "idx_matriculas_anio_estado" ON "matriculas" ("anio_escolar_id", "estado")');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS "idx_matriculas_anio_estado"');

        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_anio_fecha_derivacion"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_interesado_apoderado_id"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_interesado_personal_id"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_trgm_interesado_texto"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_trgm_destino"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_trgm_asunto"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_trgm_tipo_documento"');
        DB::statement('DROP INDEX IF EXISTS "idx_derivaciones_trgm_documento"');

        DB::statement('DROP INDEX IF EXISTS "idx_apoderados_trgm_nombres"');
        DB::statement('DROP INDEX IF EXISTS "idx_apoderados_trgm_apellidos"');
        DB::statement('DROP INDEX IF EXISTS "idx_apoderados_trgm_numero_documento"');

        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_paterno_nombres"');
        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_nombre_completo"');
        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_nombres"');
        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_apellido_materno"');
        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_apellido_paterno"');
        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_codigo_siagie"');
        DB::statement('DROP INDEX IF EXISTS "idx_estudiantes_trgm_numero_documento"');
    }
};

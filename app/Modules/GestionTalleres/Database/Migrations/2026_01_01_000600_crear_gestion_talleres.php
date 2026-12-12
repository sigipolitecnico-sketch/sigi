<?php

use App\Modules\Shared\Database\Support\ProtegeBorrado;
use App\Modules\Shared\Database\Support\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('modulos_formativos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('taller_id')->constrained('talleres')->restrictOnDelete();
            $t->foreignId('grado_id')->constrained('grados')->restrictOnDelete();
            $t->string('nombre', 150);
            $t->text('descripcion')->nullable();
            $t->boolean('activo')->default(true);
            $t->auditoria();
            $t->unique(['anio_escolar_id', 'taller_id', 'grado_id']);
        });
        ProtegeBorrado::en('modulos_formativos');

        // Conceptos y montos: SOLO la Subdirectora los crea/edita (REGLAS.md, seccion 7).
        Schema::create('conceptos_pago', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('taller_id')->constrained('talleres')->restrictOnDelete();
            $t->string('nombre', 100);
            $t->decimal('monto', 10, 2);
            $t->unsignedSmallInteger('orden')->default(1);
            $t->boolean('activo')->default(true);
            $t->auditoria();
            $t->unique(['anio_escolar_id', 'taller_id', 'nombre']);
        });
        Restricciones::check('conceptos_pago', 'monto', 'monto >= 0');
        ProtegeBorrado::en('conceptos_pago');

        // Un registro por estudiante y anio. estudiante_id/anio_escolar_id se guardan
        // a proposito para filtrar sin leer tablas de Oficina.
        Schema::create('inscripciones_taller', function (Blueprint $t) {
            $t->id();
            $t->foreignId('matricula_id')->unique()->constrained('matriculas')->restrictOnDelete();
            $t->foreignId('estudiante_id')->constrained('estudiantes')->restrictOnDelete();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('taller_id')->constrained('talleres')->restrictOnDelete();
            $t->string('origen', 20);                 // primera_asignacion | heredado | cambio
            $t->foreignId('asignado_por')->nullable()->constrained('usuarios')->restrictOnDelete(); // null si es heredado
            $t->date('fecha_asignacion')->useCurrent();
            $t->auditoria();
            $t->unique(['estudiante_id', 'anio_escolar_id']);
            $t->index(['anio_escolar_id', 'taller_id']);
        });
        Restricciones::check('inscripciones_taller', 'origen', "origen IN ('primera_asignacion','heredado','cambio')");
        ProtegeBorrado::en('inscripciones_taller');

        Schema::create('cambios_taller', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inscripcion_id')->constrained('inscripciones_taller')->restrictOnDelete();
            $t->foreignId('taller_origen_id')->constrained('talleres')->restrictOnDelete();
            $t->foreignId('taller_destino_id')->constrained('talleres')->restrictOnDelete();
            $t->foreignId('seccion_origen_id')->nullable()->constrained('secciones')->restrictOnDelete();
            $t->foreignId('seccion_destino_id')->nullable()->constrained('secciones')->restrictOnDelete(); // mismo grado (lo valida el servicio)
            $t->date('fecha_cambio');
            $t->text('motivo');
            $t->boolean('transferencia_cuota')->default(false);
            $t->foreignId('registrado_por')->constrained('usuarios')->restrictOnDelete();
            $t->timestamp('creado_en')->useCurrent();
            $t->index('inscripcion_id');
        });
        Restricciones::check('cambios_taller', 'talleres_distintos', 'taller_origen_id <> taller_destino_id');
        Restricciones::check('cambios_taller', 'motivo', 'length(btrim(motivo)) > 0');
        ProtegeBorrado::soloAgregar('cambios_taller');

        Schema::create('pagos_estudiante', function (Blueprint $t) {
            $t->id();
            $t->foreignId('inscripcion_id')->constrained('inscripciones_taller')->restrictOnDelete();
            $t->foreignId('concepto_pago_id')->constrained('conceptos_pago')->restrictOnDelete();
            $t->decimal('monto', 10, 2);              // foto del monto al generarse la deuda
            $t->string('estado', 12)->default('deuda'); // deuda | pagado | transferido
            $t->string('voucher_numero', 40)->nullable();
            $t->date('voucher_fecha')->nullable();    // fecha REAL de pago
            $t->decimal('monto_pagado', 10, 2)->nullable();
            $t->boolean('regularizado_en_anio_cerrado')->default(false); // unica excepcion de solo lectura (SOLO Subdirectora)
            $t->foreignId('transferido_a_id')->nullable()->constrained('pagos_estudiante')->restrictOnDelete();
            // Evidencia de voucher en Google Drive (cola en 2do plano + limpieza de temporal en VPS)
            $t->string('evidencia_drive_id', 128)->nullable();
            $t->string('evidencia_nombre', 180)->nullable();
            $t->string('evidencia_mime', 60)->nullable();
            $t->string('evidencia_estado', 16)->nullable(); // pendiente_subida | sincronizado | error_subida
            $t->string('evidencia_temp_path', 255)->nullable();
            $t->text('nota')->nullable();
            $t->auditoria();
            $t->unique(['inscripcion_id', 'concepto_pago_id']);
            $t->index('estado');
            $t->index('evidencia_estado');
        });
        Restricciones::check('pagos_estudiante', 'estado', "estado IN ('deuda','pagado','transferido')");
        Restricciones::check('pagos_estudiante', 'pagado_con_fecha', "estado <> 'pagado' OR voucher_fecha IS NOT NULL");
        Restricciones::check('pagos_estudiante', 'montos', 'monto >= 0 AND (monto_pagado IS NULL OR monto_pagado >= 0)');
        Restricciones::check('pagos_estudiante', 'evidencia_estado', "evidencia_estado IS NULL OR evidencia_estado IN ('pendiente_subida','sincronizado','error_subida')");
        ProtegeBorrado::en('pagos_estudiante');

        Schema::create('comunicaciones_apoderado', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estudiante_id')->constrained('estudiantes')->restrictOnDelete();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('apoderado_id')->nullable()->constrained('apoderados')->restrictOnDelete();
            $t->string('telefono_destino', 20);
            $t->string('canal', 10)->default('whatsapp');
            $t->string('asunto', 200);
            $t->text('mensaje');
            $t->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $t->timestamp('enviada_en')->useCurrent();
            $t->index(['estudiante_id', 'anio_escolar_id']);
        });
        ProtegeBorrado::soloAgregar('comunicaciones_apoderado');
    }

    public function down(): void
    {
        Schema::dropIfExists('comunicaciones_apoderado');
        Schema::dropIfExists('pagos_estudiante');
        Schema::dropIfExists('cambios_taller');
        Schema::dropIfExists('inscripciones_taller');
        Schema::dropIfExists('conceptos_pago');
        Schema::dropIfExists('modulos_formativos');
    }
};

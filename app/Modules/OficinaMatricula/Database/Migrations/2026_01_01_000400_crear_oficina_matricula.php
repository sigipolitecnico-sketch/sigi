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
        Schema::create('apoderados', function (Blueprint $t) {
            $t->id();
            $t->string('apellidos', 120);
            $t->string('nombres', 120);
            $t->string('tipo_documento', 12)->nullable();      // dni | ce | pasaporte | otro
            $t->string('numero_documento', 15)->nullable()->unique(); // alfanumerico, opcional, unico si se llena
            $t->string('telefono', 20)->nullable();   // se usa para WhatsApp (modulo Talleres, via contrato)
            $t->boolean('activo')->default(true);
            $t->auditoria();
            $t->index('apellidos');
        });
        Restricciones::check('apoderados', 'documento_completo', '(tipo_documento IS NULL) = (numero_documento IS NULL)');
        Restricciones::check('apoderados', 'tipo_documento', "tipo_documento IS NULL OR tipo_documento IN ('dni','ce','pasaporte','otro')");
        Restricciones::check('apoderados', 'formato_documento', "numero_documento IS NULL OR (tipo_documento = 'dni' AND numero_documento ~ '^[0-9]{8}$') OR (tipo_documento <> 'dni' AND numero_documento ~ '^[A-Za-z0-9]{4,15}$')");
        ProtegeBorrado::en('apoderados');

        // Ficha unica del estudiante. La llave real es el ID interno.
        // DNI y codigo SIAGIE: opcionales, separados, unicos solo cuando se llenan.
        Schema::create('estudiantes', function (Blueprint $t) {
            $t->id();
            $t->string('apellido_paterno', 60);
            $t->string('apellido_materno', 60)->nullable();
            $t->string('nombres', 100);
            $t->string('tipo_documento', 12)->nullable();      // dni | ce | pasaporte | otro
            $t->string('numero_documento', 15)->nullable()->unique(); // alfanumerico, opcional, unico si se llena
            $t->char('codigo_siagie', 14)->nullable()->unique();
            $t->foreignId('apoderado_id')->nullable()->constrained('apoderados')->restrictOnDelete();
            $t->string('direccion', 255)->nullable();
            $t->string('estado', 12)->default('activo');  // activo | trasladado | retirado
            $t->date('fecha_salida')->nullable();
            $t->text('motivo_salida')->nullable();
            $t->auditoria();
            $t->index(['apellido_paterno', 'apellido_materno', 'nombres']);
            $t->index('apoderado_id');
        });
        Restricciones::check('estudiantes', 'documento_completo', '(tipo_documento IS NULL) = (numero_documento IS NULL)');
        Restricciones::check('estudiantes', 'tipo_documento', "tipo_documento IS NULL OR tipo_documento IN ('dni','ce','pasaporte','otro')");
        Restricciones::check('estudiantes', 'formato_documento', "numero_documento IS NULL OR (tipo_documento = 'dni' AND numero_documento ~ '^[0-9]{8}$') OR (tipo_documento <> 'dni' AND numero_documento ~ '^[A-Za-z0-9]{4,15}$')");
        Restricciones::check('estudiantes', 'siagie', "codigo_siagie IS NULL OR codigo_siagie ~ '^[0-9]{14}$'");
        Restricciones::check('estudiantes', 'estado', "estado IN ('activo','trasladado','retirado')");
        ProtegeBorrado::en('estudiantes');

        // Matricula anual independiente (grado se deduce de la seccion).
        Schema::create('matriculas', function (Blueprint $t) {
            $t->id();
            $t->foreignId('estudiante_id')->constrained('estudiantes')->restrictOnDelete();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('seccion_id')->constrained('secciones')->restrictOnDelete();
            $t->string('tipo', 12);                     // nuevo | ratificacion | traslado
            $t->string('estado', 12)->default('matriculado'); // matriculado | trasladado | retirado | anulada
            $t->date('fecha_matricula')->useCurrent();
            $t->text('observacion')->nullable();
            $t->auditoria();
            $t->anulacion();
            $t->index(['anio_escolar_id', 'seccion_id']);
        });
        Restricciones::check('matriculas', 'tipo', "tipo IN ('nuevo','ratificacion','traslado')");
        Restricciones::check('matriculas', 'estado', "estado IN ('matriculado','trasladado','retirado','anulada')");
        Restricciones::unicoParcial('matriculas', 'estudiante_anio', '(estudiante_id, anio_escolar_id)', "estado <> 'anulada'");
        ProtegeBorrado::en('matriculas');

        Schema::create('derivacion_documentos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->unsignedInteger('numero');
            $t->date('fecha_ingreso');
            $t->string('documento', 200);
            // Interesado: personal del colegio, apoderado, o texto libre (exactamente uno)
            $t->foreignId('interesado_personal_id')->nullable()->constrained('personal')->restrictOnDelete();
            $t->foreignId('interesado_apoderado_id')->nullable()->constrained('apoderados')->restrictOnDelete();
            $t->string('interesado_texto', 200)->nullable();
            $t->string('tipo_documento', 80);
            $t->text('asunto');
            $t->string('destino', 150)->nullable();
            $t->date('fecha_derivacion')->nullable();
            $t->text('observacion')->nullable();
            $t->auditoria();
            $t->anulacion();
            $t->unique(['anio_escolar_id', 'numero']);
        });
        Restricciones::check('derivacion_documentos', 'interesado',
            'num_nonnulls(interesado_personal_id, interesado_apoderado_id, interesado_texto) = 1');
        ProtegeBorrado::en('derivacion_documentos');
    }

    public function down(): void
    {
        Schema::dropIfExists('derivacion_documentos');
        Schema::dropIfExists('matriculas');
        Schema::dropIfExists('estudiantes');
        Schema::dropIfExists('apoderados');
    }
};

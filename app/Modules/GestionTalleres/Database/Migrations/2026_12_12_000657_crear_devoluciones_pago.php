<?php

use App\Modules\Shared\Database\Support\ProtegeBorrado;
use App\Modules\Shared\Database\Support\Restricciones;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Devoluciones de dinero a un alumno (solo Subdirectora). Tabla de solo agregar: nunca se edita ni se borra.
 * El pago original se conserva; la devolución queda como una línea aparte en el historial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('devoluciones_pago', function (Blueprint $t) {
            $t->id();
            $t->foreignId('pago_estudiante_id')->constrained('pagos_estudiante')->restrictOnDelete();
            $t->decimal('monto', 10, 2);
            $t->date('fecha');
            $t->text('motivo');
            $t->boolean('sigue_debiendo');
            $t->string('constancia_ubicacion', 255)->nullable(); // drive:<id> | local:<ruta>
            $t->string('constancia_nombre', 180)->nullable();
            $t->string('constancia_mime', 60)->nullable();
            $t->foreignId('registrado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamp('creado_en')->useCurrent();
            $t->index('pago_estudiante_id');
        });

        Restricciones::check('devoluciones_pago', 'monto', 'monto > 0');
        Restricciones::check('devoluciones_pago', 'motivo', 'length(btrim(motivo)) > 0');
        ProtegeBorrado::soloAgregar('devoluciones_pago');
    }

    public function down(): void
    {
        Schema::dropIfExists('devoluciones_pago');
    }
};

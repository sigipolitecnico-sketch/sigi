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
        Schema::table('usuarios', function (Blueprint $t) {
            $t->foreign('personal_id')->references('id')->on('personal')->restrictOnDelete();
        });

        // ---- Anios escolares ----
        Schema::create('anios_escolares', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('anio')->unique();
            $t->string('estado', 12)->default('planificado'); // planificado | activo | cerrado
            $t->date('fecha_apertura')->nullable();
            $t->date('fecha_cierre')->nullable();
            $t->auditoria();
        });
        Restricciones::check('anios_escolares', 'estado', "estado IN ('planificado','activo','cerrado')");
        Restricciones::check('anios_escolares', 'rango', 'anio BETWEEN 2000 AND 2100');
        Restricciones::unicoParcial('anios_escolares', 'un_solo_activo', '(estado)', "estado = 'activo'");
        ProtegeBorrado::en('anios_escolares');

        // ---- Grados (catalogo global 1ro a 5to) ----
        Schema::create('grados', function (Blueprint $t) {
            $t->id();
            $t->unsignedSmallInteger('numero')->unique();
            $t->string('nombre', 10);
            $t->boolean('activo')->default(true);
            $t->auditoria();
        });
        Restricciones::check('grados', 'numero', 'numero BETWEEN 1 AND 5');
        ProtegeBorrado::en('grados');

        // ---- Secciones (por anio y grado; letras editables A..G) ----
        Schema::create('secciones', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('grado_id')->constrained('grados')->restrictOnDelete();
            $t->char('letra', 1);
            $t->boolean('activo')->default(true);
            $t->auditoria();
            $t->unique(['anio_escolar_id', 'grado_id', 'letra']);
        });
        Restricciones::check('secciones', 'letra', "letra ~ '^[A-Z]$'");
        ProtegeBorrado::en('secciones');

        // ---- Catalogo de talleres ----
        Schema::create('talleres', function (Blueprint $t) {
            $t->id();
            $t->string('codigo', 20)->unique();
            $t->string('nombre', 100);
            $t->boolean('activo')->default(true);
            $t->auditoria();
        });
        ProtegeBorrado::en('talleres');

        // ---- Asignacion de talleres a Jefes de Taller (historica, por anio) ----
        Schema::create('asignaciones_jefe_taller', function (Blueprint $t) {
            $t->id();
            $t->foreignId('anio_escolar_id')->constrained('anios_escolares')->restrictOnDelete();
            $t->foreignId('taller_id')->constrained('talleres')->restrictOnDelete();
            $t->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete(); // el Jefe
            $t->date('fecha_inicio');
            $t->date('fecha_fin')->nullable();   // al reasignar NO se borra: se cierra con fecha_fin
            $t->text('motivo')->nullable();
            $t->auditoria();
            $t->index(['usuario_id', 'anio_escolar_id']);
        });
        Restricciones::check('asignaciones_jefe_taller', 'fechas', 'fecha_fin IS NULL OR fecha_fin >= fecha_inicio');
        Restricciones::unicoParcial('asignaciones_jefe_taller', 'un_jefe_vigente', '(anio_escolar_id, taller_id)', 'fecha_fin IS NULL');
        ProtegeBorrado::en('asignaciones_jefe_taller');

        // ---- Historial de roles por usuario (linea de tiempo) ----
        Schema::create('historial_roles_usuario', function (Blueprint $t) {
            $t->id();
            $t->foreignId('usuario_id')->constrained('usuarios')->restrictOnDelete();
            $t->string('rol', 50); // slug del rol (spatie roles.name), copiado a proposito
            $t->timestamp('fecha_inicio');
            $t->timestamp('fecha_fin')->nullable();
            $t->foreignId('asignado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->foreignId('retirado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->text('motivo_retiro')->nullable();
            $t->timestamps();
            $t->index(['usuario_id', 'rol']);
        });
        Restricciones::unicoParcial('historial_roles_usuario', 'rol_vigente', '(usuario_id, rol)', 'fecha_fin IS NULL');
        ProtegeBorrado::en('historial_roles_usuario');

        // ---- Respaldos de base de datos ----
        Schema::create('respaldos_bd', function (Blueprint $t) {
            $t->id();
            $t->string('tipo', 10);               // automatico | manual
            $t->string('archivo', 255)->nullable();
            $t->unsignedBigInteger('tamano_bytes')->nullable();
            $t->string('estado', 10)->default('ok'); // ok | error
            $t->text('mensaje')->nullable();
            $t->foreignId('usuario_id')->nullable()->constrained('usuarios')->restrictOnDelete();
            $t->timestamp('realizado_en');
            $t->timestamps();
            $t->index('realizado_en');
        });
        Restricciones::check('respaldos_bd', 'tipo', "tipo IN ('automatico','manual')");
        Restricciones::check('respaldos_bd', 'estado', "estado IN ('ok','error')");
        ProtegeBorrado::en('respaldos_bd');
    }

    public function down(): void
    {
        Schema::dropIfExists('respaldos_bd');
        Schema::dropIfExists('historial_roles_usuario');
        Schema::dropIfExists('asignaciones_jefe_taller');
        Schema::dropIfExists('talleres');
        Schema::dropIfExists('secciones');
        Schema::dropIfExists('grados');
        Schema::dropIfExists('anios_escolares');
        Schema::table('usuarios', fn (Blueprint $t) => $t->dropForeign(['personal_id']));
    }
};

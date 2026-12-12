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
        Schema::create('personal', function (Blueprint $t) {
            $t->id();
            $t->string('nombres', 100);
            $t->string('apellido_paterno', 60);
            $t->string('apellido_materno', 60)->nullable();
            $t->char('dni', 8)->nullable()->unique();      // opcional hasta regularizar
            $t->string('celular', 20)->nullable();
            $t->string('especialidad', 120)->nullable();
            $t->string('cargo', 120)->nullable();
            $t->text('aulas_a_cargo')->nullable();         // opcional, usado para Auxiliares
            $t->string('condicion_laboral', 12)->nullable(); // nombrado | contratado
            $t->unsignedSmallInteger('total_horas')->default(0); // lo recalcula PersonalService
            $t->date('fecha_ingreso')->nullable();
            $t->boolean('activo')->default(true);
            $t->date('fecha_cese')->nullable();
            $t->text('motivo_inactivacion')->nullable();
            $t->auditoria();
            $t->index(['apellido_paterno', 'apellido_materno', 'nombres']);
        });
        Restricciones::check('personal', 'dni', "dni IS NULL OR dni ~ '^[0-9]{8}$'");
        Restricciones::check('personal', 'condicion', "condicion_laboral IS NULL OR condicion_laboral IN ('nombrado','contratado')");
        ProtegeBorrado::en('personal');

        // Areas o cursos a cargo: totalmente flexibles, con horas.
        Schema::create('personal_areas_cursos', function (Blueprint $t) {
            $t->id();
            $t->foreignId('personal_id')->constrained('personal')->restrictOnDelete();
            $t->string('nombre', 120);
            $t->unsignedSmallInteger('horas')->default(0);
            $t->boolean('activo')->default(true);
            $t->auditoria();
            $t->index('personal_id');
        });
        ProtegeBorrado::en('personal_areas_cursos');
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_areas_cursos');
        Schema::dropIfExists('personal');
    }
};

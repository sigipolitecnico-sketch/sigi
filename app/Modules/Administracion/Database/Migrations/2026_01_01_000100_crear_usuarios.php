<?php

use App\Modules\Shared\Database\Support\ProtegeBorrado;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('usuarios', function (Blueprint $t) {
            $t->id();
            // FK a personal se agrega en 000300 (personal se crea despues de usuarios).
            $t->unsignedBigInteger('personal_id')->unique();
            $t->string('usuario', 60)->unique();          // DNI o nombre de usuario
            $t->string('password');
            $t->boolean('activo')->default(true);
            $t->timestamp('ultimo_acceso_en')->nullable();
            $t->timestamp('cierre_forzado_en')->nullable(); // el middleware invalida sesiones anteriores a esta fecha
            $t->timestamp('bloqueado_en')->nullable();
            $t->string('motivo_bloqueo')->nullable();     // 'personal_inactivo', 'sin_roles', 'manual'
            $t->rememberToken();
            $t->auditoria();
        });

        ProtegeBorrado::en('usuarios');
    }

    public function down(): void
    {
        Schema::dropIfExists('usuarios');
    }
};

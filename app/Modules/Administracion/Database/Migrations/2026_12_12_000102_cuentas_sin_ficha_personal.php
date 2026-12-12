<?php

use App\Modules\Administracion\Database\Seeders\RolesPermisosSeeder;
use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Desde dic. 2026 las cuentas de usuario ya no exigen ficha de Personal (decisión de la usuaria).
 *  - Agrega usuarios.nombre_encargado (texto que escribe el Administrador al crear la cuenta).
 *  - usuarios.personal_id pasa a opcional; las cuentas antiguas lo conservan como dato histórico.
 *  - Re-aplica Permisos::MATRIZ (Gestión de Personal pasa a la Oficinista).
 *  - Copia a nombre_encargado el nombre de la ficha de cada cuenta existente, consultándolo por el
 *    contrato PersonalLookupService (sin leer tablas ajenas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $t) {
            $t->string('nombre_encargado', 150)->nullable()->after('id');
            $t->unsignedBigInteger('personal_id')->nullable()->change();
        });

        // Gestión de Personal pasa del Administrador a la Oficinista: re-aplica la matriz de permisos.
        if (Schema::hasTable(config('permission.table_names.roles', 'roles')) && DB::table(config('permission.table_names.roles', 'roles'))->exists()) {
            (new RolesPermisosSeeder)->run();
        }

        $cuentas = DB::table('usuarios')->whereNotNull('personal_id')->get(['id', 'personal_id', 'usuario']);
        if ($cuentas->isEmpty()) {
            return;
        }

        $fichas = app(PersonalLookupService::class)->obtenerPorIds(
            $cuentas->pluck('personal_id')->map(fn ($id) => (int) $id)->all(),
        );

        foreach ($cuentas as $c) {
            DB::table('usuarios')->where('id', $c->id)->update([
                'nombre_encargado' => $fichas[(int) $c->personal_id]['nombre_completo'] ?? $c->usuario,
            ]);
        }
    }

    public function down(): void
    {
        // Sin vuelta atrás: las cuentas ya no dependen de Personal.
    }
};

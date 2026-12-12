<?php

namespace App\Modules\Administracion\Database\Seeders;

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * SOLO DESARROLLO. Usuario admin / admin con todos los roles a la vez para probar
 * el selector de rol del sidebar. Nunca se ejecuta fuera de local/testing.
 */
class UsuarioDesarrolloSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('UsuarioDesarrolloSeeder omitido: solo corre en local/testing.');

            return;
        }

        if (app()->environment('testing')) {
            AnioEscolar::firstOrCreate(
                ['anio' => 2026],
                ['estado' => 'activo', 'fecha_apertura' => '2026-03-01']
            );
        }

        $usuario = Usuario::updateOrCreate(
            ['usuario' => 'admin'],
            [
                'nombre_encargado' => 'Administrador de desarrollo',
                'password' => 'admin',          // se hashea por el cast 'hashed'
                'activo' => true,
            ]
        );

        foreach (array_keys(Permisos::ROLES) as $rol) {
            $usuario->assignRole($rol);

            $vigente = DB::table('historial_roles_usuario')
                ->where('usuario_id', $usuario->id)->where('rol', $rol)->whereNull('fecha_fin')->exists();

            if (! $vigente) {
                DB::table('historial_roles_usuario')->insert([
                    'usuario_id' => $usuario->id, 'rol' => $rol,
                    'fecha_inicio' => now(), 'created_at' => now(), 'updated_at' => now(),
                ]);
            }
        }
    }
}

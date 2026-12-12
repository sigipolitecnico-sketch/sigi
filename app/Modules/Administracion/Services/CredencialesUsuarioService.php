<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class CredencialesUsuarioService
{
    public function actualizar(
        Usuario $usuario,
        string $nuevoUsuario,
        ?string $nuevaPassword = null,
        bool $cerrarSesionesActivas = false,
        ?string $motivo = null,
    ): Usuario {
        $usuarioLimpio = trim($nuevoUsuario);
        $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
        $cambiaPassword = $nuevaPassword !== null && $nuevaPassword !== '';

        $duplicado = Usuario::query()
            ->where('usuario', $usuarioLimpio)
            ->whereKeyNot($usuario->id)
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages([
                'usuario' => 'El nombre de usuario ingresado ya pertenece a otra cuenta.',
            ]);
        }

        return DB::transaction(function () use ($usuario, $usuarioLimpio, $nuevaPassword, $cambiaPassword, $cerrarSesionesActivas, $motivoLimpio) {
            $antes = [
                'usuario' => $usuario->usuario,
            ];

            $campos = ['usuario' => $usuarioLimpio];
            if ($cambiaPassword) {
                $campos['password'] = $nuevaPassword;
            }
            if ($cerrarSesionesActivas) {
                $campos['cierre_forzado_en'] = now();
            }

            $usuario->fill($campos);
            $usuario->save();

            if ($cerrarSesionesActivas && Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $usuario->id)->delete();
            }

            AuditoriaService::registrar(
                'actualizar_credenciales',
                $usuario,
                $antes,
                [
                    'usuario' => $usuarioLimpio,
                    'password_renovado' => $cambiaPassword,
                    'cierre_forzado_aplicado' => $cerrarSesionesActivas,
                ],
                $motivoLimpio,
            );

            return $usuario->fresh();
        });
    }
}

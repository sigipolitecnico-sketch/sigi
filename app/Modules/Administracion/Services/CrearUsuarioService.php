<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\HistorialRolUsuario;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CrearUsuarioService
{
    /**
     * @param  array{nombre_encargado:string, usuario:string, password:string, roles:list<string>}  $datos
     */
    public function ejecutar(array $datos, ?int $actorId = null): Usuario
    {
        $nombreEncargado = trim((string) $datos['nombre_encargado']);
        $nombreUsuario = trim($datos['usuario']);
        $roles = array_values(array_unique($datos['roles'] ?? []));
        $autorId = $actorId ?? (Auth::id() !== null ? (int) Auth::id() : null);

        if (mb_strlen($nombreEncargado) < 3) {
            throw ValidationException::withMessages([
                'nombre_encargado' => 'Escriba el nombre de la persona encargada de la cuenta.',
            ]);
        }

        if (Usuario::query()->where('usuario', $nombreUsuario)->exists()) {
            throw ValidationException::withMessages([
                'usuario' => 'El nombre de usuario ingresado ya está en uso.',
            ]);
        }

        foreach ($roles as $rol) {
            if (! array_key_exists($rol, Permisos::ROLES)) {
                throw ValidationException::withMessages([
                    'roles' => "El rol '{$rol}' no es válido.",
                ]);
            }
        }

        return DB::transaction(function () use ($nombreEncargado, $nombreUsuario, $datos, $roles, $autorId) {
            $ahora = now();
            $sinRoles = $roles === [];

            $usuario = Usuario::create([
                'nombre_encargado' => $nombreEncargado,
                'usuario' => $nombreUsuario,
                'password' => $datos['password'],
                'activo' => true,
                'bloqueado_en' => $sinRoles ? $ahora : null,
                'motivo_bloqueo' => $sinRoles ? 'sin_roles' : null,
            ]);

            foreach ($roles as $rol) {
                $usuario->assignRole($rol);

                HistorialRolUsuario::create([
                    'usuario_id' => $usuario->id,
                    'rol' => $rol,
                    'fecha_inicio' => $ahora,
                    'asignado_por' => $autorId,
                ]);
            }

            AuditoriaService::registrar(
                'crear_usuario',
                $usuario,
                null,
                [
                    'nombre_encargado' => $nombreEncargado,
                    'usuario' => $nombreUsuario,
                    'roles_iniciales' => $roles,
                ],
            );

            return $usuario->fresh(['roles']);
        });
    }
}

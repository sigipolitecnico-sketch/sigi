<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\HistorialRolUsuario;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class RolesUsuarioService
{
    public function asignarRol(Usuario $usuario, string $rol, ?int $actorId = null): Usuario
    {
        if (! array_key_exists($rol, Permisos::ROLES)) {
            throw ValidationException::withMessages([
                'rol' => 'El rol seleccionado no es válido.',
            ]);
        }

        $yaVigente = HistorialRolUsuario::query()
            ->where('usuario_id', $usuario->id)
            ->where('rol', $rol)
            ->whereNull('fecha_fin')
            ->exists();

        if ($yaVigente || $usuario->hasRole($rol)) {
            throw ValidationException::withMessages([
                'rol' => 'El usuario ya tiene asignado este rol de forma vigente.',
            ]);
        }

        $autorId = $actorId ?? (Auth::id() !== null ? (int) Auth::id() : null);

        return DB::transaction(function () use ($usuario, $rol, $autorId) {
            $ahora = now();

            $usuario->assignRole($rol);

            HistorialRolUsuario::create([
                'usuario_id' => $usuario->id,
                'rol' => $rol,
                'fecha_inicio' => $ahora,
                'asignado_por' => $autorId,
            ]);

            // Si estaba bloqueado exclusivamente por falta de roles, levantar bloqueo
            if ($usuario->motivo_bloqueo === 'sin_roles') {
                $usuario->fill([
                    'bloqueado_en' => null,
                    'motivo_bloqueo' => null,
                ]);
                $usuario->save();
            }

            AuditoriaService::registrar(
                'asignar_rol',
                $usuario,
                null,
                ['rol' => $rol],
            );

            return $usuario->fresh(['roles', 'historialRoles']);
        });
    }

    public function retirarRol(Usuario $usuario, string $rol, string $motivoRetiro, ?int $actorId = null): Usuario
    {
        $motivoLimpio = trim($motivoRetiro);
        if ($motivoLimpio === '') {
            throw ValidationException::withMessages([
                'motivo_retiro' => 'Debe indicar el motivo del retiro del rol.',
            ]);
        }

        $autorId = $actorId ?? (Auth::id() !== null ? (int) Auth::id() : null);

        if ($autorId !== null && (int) $usuario->id === $autorId && $rol === Permisos::ROL_ADMIN) {
            throw ValidationException::withMessages([
                'rol' => 'No puede retirarse a sí mismo el rol de Administrador del Sistema.',
            ]);
        }

        if (! $usuario->hasRole($rol)) {
            throw ValidationException::withMessages([
                'rol' => 'El usuario no posee actualmente el rol indicado.',
            ]);
        }

        return DB::transaction(function () use ($usuario, $rol, $motivoLimpio, $autorId) {
            $ahora = now();

            $filaVigente = HistorialRolUsuario::query()
                ->where('usuario_id', $usuario->id)
                ->where('rol', $rol)
                ->whereNull('fecha_fin')
                ->first();

            if ($filaVigente !== null) {
                $filaVigente->fill([
                    'fecha_fin' => $ahora,
                    'retirado_por' => $autorId,
                    'motivo_retiro' => $motivoLimpio,
                ]);
                $filaVigente->save();
            } else {
                // Respaldo defensivo si el usuario tenia el rol en Spatie sin fila abierta
                HistorialRolUsuario::create([
                    'usuario_id' => $usuario->id,
                    'rol' => $rol,
                    'fecha_inicio' => $ahora,
                    'fecha_fin' => $ahora,
                    'retirado_por' => $autorId,
                    'motivo_retiro' => $motivoLimpio,
                ]);
            }

            $usuario->removeRole($rol);
            $usuario->unsetRelation('roles');

            $rolesRestantes = $usuario->roles()->pluck('name')->values()->all();
            $quedoSinRoles = $rolesRestantes === [];

            if ($quedoSinRoles) {
                $usuario->fill([
                    'bloqueado_en' => $ahora,
                    'motivo_bloqueo' => 'sin_roles',
                ]);
                $usuario->save();
            }

            AuditoriaService::registrar(
                'retirar_rol',
                $usuario,
                ['rol_retirado' => $rol],
                [
                    'roles_restantes' => $rolesRestantes,
                    'bloqueado_por_sin_roles' => $quedoSinRoles,
                ],
                $motivoLimpio,
            );

            return $usuario->fresh(['roles', 'historialRoles']);
        });
    }
}

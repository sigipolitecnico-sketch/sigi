<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

final class EstadoCuentaUsuarioService
{
    public function bloquearManual(Usuario $usuario, ?string $observacion = null): Usuario
    {
        if (Auth::id() !== null && (int) $usuario->id === (int) Auth::id()) {
            throw ValidationException::withMessages([
                'usuario' => 'No puede bloquear su propia cuenta activa.',
            ]);
        }

        $motivoAuditoria = $observacion !== null && trim($observacion) !== '' ? trim($observacion) : 'manual';

        return DB::transaction(function () use ($usuario, $motivoAuditoria) {
            $ahora = now();
            $antes = [
                'activo' => $usuario->activo,
                'bloqueado_en' => $usuario->bloqueado_en?->toIso8601String(),
                'motivo_bloqueo' => $usuario->motivo_bloqueo,
            ];

            $usuario->fill([
                'bloqueado_en' => $ahora,
                'motivo_bloqueo' => 'manual',
            ]);
            $usuario->save();

            if (Schema::hasTable('sessions')) {
                DB::table('sessions')->where('user_id', $usuario->id)->delete();
            }

            AuditoriaService::registrar(
                'bloquear_usuario',
                $usuario,
                $antes,
                [
                    'bloqueado_en' => $ahora->toIso8601String(),
                    'motivo_bloqueo' => 'manual',
                ],
                $motivoAuditoria,
            );

            return $usuario->fresh();
        });
    }

    public function desbloquear(Usuario $usuario, ?string $observacion = null): Usuario
    {
        if ($usuario->roles()->count() === 0) {
            throw ValidationException::withMessages([
                'usuario' => 'Asigne al menos un rol vigente antes de desbloquear la cuenta.',
            ]);
        }

        $motivoAuditoria = $observacion !== null && trim($observacion) !== '' ? trim($observacion) : null;

        return DB::transaction(function () use ($usuario, $motivoAuditoria) {
            $antes = [
                'activo' => $usuario->activo,
                'bloqueado_en' => $usuario->bloqueado_en?->toIso8601String(),
                'motivo_bloqueo' => $usuario->motivo_bloqueo,
            ];

            $usuario->fill([
                'activo' => true,
                'bloqueado_en' => null,
                'motivo_bloqueo' => null,
            ]);
            $usuario->save();

            AuditoriaService::registrar(
                'desbloquear_usuario',
                $usuario,
                $antes,
                [
                    'activo' => true,
                    'bloqueado_en' => null,
                    'motivo_bloqueo' => null,
                ],
                $motivoAuditoria,
            );

            return $usuario->fresh();
        });
    }

    public function forzarCierreSesion(Usuario $usuario): Usuario
    {
        return DB::transaction(function () use ($usuario) {
            $antesTs = $usuario->cierre_forzado_en?->toIso8601String();
            $ahora = now();

            if ($usuario->cierre_forzado_en !== null && $usuario->cierre_forzado_en->equalTo($ahora)) {
                $ahora = $ahora->copy()->addSecond();
            }

            $usuario->fill([
                'cierre_forzado_en' => $ahora,
            ]);
            $usuario->save();

            if (Schema::hasTable('sessions') && (Auth::id() === null || (int) $usuario->id !== (int) Auth::id())) {
                DB::table('sessions')->where('user_id', $usuario->id)->delete();
            }

            AuditoriaService::registrar(
                'forzar_cierre_sesion',
                $usuario,
                ['cierre_forzado_en' => $antesTs],
                ['cierre_forzado_en' => $ahora->toIso8601String()],
            );

            return $usuario->fresh();
        });
    }
}

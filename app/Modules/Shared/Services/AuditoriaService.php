<?php

namespace App\Modules\Shared\Services;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class AuditoriaService
{
    /** Registra un evento en audit_log (tabla de solo agregar). */
    public static function registrar(
        string $accion,
        Model|string $objeto,
        ?array $antes = null,
        ?array $despues = null,
        ?string $motivo = null,
    ): void {
        $oculto = $objeto instanceof Model ? $objeto->getHidden() : [];
        $limpiar = fn (?array $d) => $d === null ? null : array_diff_key($d, array_flip($oculto));

        $tabla = $objeto instanceof Model ? $objeto->getTable() : $objeto;
        $id = $objeto instanceof Model ? $objeto->getKey() : null;

        DB::table('audit_log')->insert([
            'usuario_id' => Auth::id(),
            'rol_activo' => session('rol_activo'),
            // La columna admite 80 caracteres; el recorte solo evita que un nombre
            // demasiado largo haga fallar la operación que se está auditando.
            'accion' => mb_substr($accion, 0, 80),
            'tabla' => $tabla,
            'registro_id' => $id !== null ? (string) $id : null,
            'antes' => $antes === null ? null : json_encode($limpiar($antes)),
            'despues' => $despues === null ? null : json_encode($limpiar($despues)),
            'motivo' => $motivo,
            'ip' => request()?->ip(),
            'creado_en' => now(),
        ]);
    }
}

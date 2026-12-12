<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class AsignacionJefeTallerService
{
    /**
     * @return array{
     *   asignaciones_vigentes: list<array<string, mixed>>,
     *   historial_cerrado: list<array<string, mixed>>,
     *   jefes_elegibles: list<array{usuario_id:int, usuario:string, nombre_completo:string, dni:?string}>
     * }
     */
    public function datosDelAnio(int $anioEscolarId): array
    {
        $candidatos = Usuario::query()
            ->where('activo', true)
            ->whereNull('bloqueado_en')
            ->whereHas('roles', fn ($q) => $q->where('name', Permisos::ROL_JEFE_TALLER))
            ->orderBy('usuario')
            ->get(['id', 'nombre_encargado', 'usuario']);

        $asignaciones = $anioEscolarId > 0
            ? AsignacionJefeTaller::query()
                ->with(['taller:id,codigo,nombre,activo', 'usuario:id,nombre_encargado,usuario'])
                ->where('anio_escolar_id', $anioEscolarId)
                ->orderByDesc('fecha_inicio')
                ->orderByDesc('id')
                ->get()
            : collect();

        $mapearAsignacion = function (AsignacionJefeTaller $a): array {
            return [
                'id' => (int) $a->id,
                'anio_escolar_id' => (int) $a->anio_escolar_id,
                'taller_id' => (int) $a->taller_id,
                'taller_codigo' => (string) ($a->taller?->codigo ?? ''),
                'taller_nombre' => (string) ($a->taller?->nombre ?? ''),
                'usuario_id' => (int) $a->usuario_id,
                'usuario_login' => (string) ($a->usuario?->usuario ?? ''),
                'jefe_nombre' => $a->usuario?->nombre_encargado ?? ($a->usuario?->usuario ?? "Usuario #{$a->usuario_id}"),
                'jefe_dni' => null,
                'fecha_inicio' => $a->fecha_inicio?->toDateString(),
                'fecha_fin' => $a->fecha_fin?->toDateString(),
                'motivo' => $a->motivo,
            ];
        };

        $vigentes = $asignaciones
            ->filter(fn (AsignacionJefeTaller $a) => $a->fecha_fin === null)
            ->sortBy(fn (AsignacionJefeTaller $a) => $a->taller?->nombre ?? '')
            ->map($mapearAsignacion)
            ->values()
            ->all();

        $cerradas = $asignaciones
            ->filter(fn (AsignacionJefeTaller $a) => $a->fecha_fin !== null)
            ->map($mapearAsignacion)
            ->values()
            ->all();

        $jefesElegibles = $candidatos
            ->map(fn (Usuario $u) => [
                'usuario_id' => (int) $u->id,
                'usuario' => (string) $u->usuario,
                'nombre_completo' => $u->nombre_encargado ?? $u->usuario,
                'dni' => null,
            ])
            ->sortBy('nombre_completo')
            ->values()
            ->all();

        return [
            'asignaciones_vigentes' => $vigentes,
            'historial_cerrado' => $cerradas,
            'jefes_elegibles' => $jefesElegibles,
        ];
    }

    public function asignar(
        int $anioEscolarId,
        int $tallerId,
        int $usuarioId,
        string $fechaInicio,
        ?string $motivo = null,
    ): AsignacionJefeTaller {
        $anio = $this->asegurarAnioEditable($anioEscolarId);

        $taller = Taller::query()->find($tallerId);
        if ($taller === null || ! $taller->activo) {
            throw ValidationException::withMessages([
                'taller_id' => 'Seleccione un taller activo del catálogo.',
            ]);
        }

        $jefe = Usuario::query()->find($usuarioId);
        if (
            $jefe === null
            || ! $jefe->activo
            || $jefe->bloqueado_en !== null
            || ! $jefe->hasRole(Permisos::ROL_JEFE_TALLER)
        ) {
            throw ValidationException::withMessages([
                'usuario_id' => 'El usuario seleccionado debe estar activo y contar con el rol vigente de Jefe de Taller.',
            ]);
        }

        $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

        return DB::transaction(function () use ($anio, $taller, $jefe, $fechaInicio, $motivoLimpio) {
            $vigente = AsignacionJefeTaller::query()
                ->where('anio_escolar_id', $anio->id)
                ->where('taller_id', $taller->id)
                ->whereNull('fecha_fin')
                ->first();

            if ($vigente !== null) {
                if ((int) $vigente->usuario_id === (int) $jefe->id) {
                    throw ValidationException::withMessages([
                        'usuario_id' => 'Este Jefe de Taller ya tiene asignado el taller de forma vigente en este año.',
                    ]);
                }

                $inicioAnterior = $vigente->fecha_inicio->toDateString();
                if ($fechaInicio < $inicioAnterior) {
                    throw ValidationException::withMessages([
                        'fecha_inicio' => "La nueva fecha de inicio ({$fechaInicio}) no puede ser anterior al inicio de la asignación vigente ({$inicioAnterior}).",
                    ]);
                }

                $vigente->fill([
                    'fecha_fin' => $fechaInicio,
                    'motivo' => $motivoLimpio ?? $vigente->motivo,
                ]);
                $vigente->save();

                AuditoriaService::registrar(
                    'reasignar_cierre_jefe_taller',
                    $vigente,
                    ['fecha_fin' => null],
                    ['fecha_fin' => $fechaInicio, 'reemplazado_por_usuario_id' => $jefe->id],
                    $motivoLimpio,
                );
            }

            $nueva = AsignacionJefeTaller::create([
                'anio_escolar_id' => $anio->id,
                'taller_id' => $taller->id,
                'usuario_id' => $jefe->id,
                'fecha_inicio' => $fechaInicio,
                'fecha_fin' => null,
                'motivo' => $motivoLimpio,
            ]);

            AuditoriaService::registrar(
                'asignar_jefe_taller',
                $nueva,
                null,
                [
                    'anio_escolar_id' => $anio->id,
                    'taller_id' => $taller->id,
                    'usuario_id' => $jefe->id,
                    'fecha_inicio' => $fechaInicio,
                ],
                $motivoLimpio,
            );

            return $nueva;
        });
    }

    public function finalizar(
        AsignacionJefeTaller $asignacion,
        string $fechaFin,
        ?string $motivo = null,
    ): AsignacionJefeTaller {
        $this->asegurarAnioEditable((int) $asignacion->anio_escolar_id);

        if ($asignacion->fecha_fin !== null) {
            throw ValidationException::withMessages([
                'asignacion' => 'Esta asignación de Jefe de Taller ya se encontraba finalizada.',
            ]);
        }

        $inicio = $asignacion->fecha_inicio->toDateString();
        if ($fechaFin < $inicio) {
            throw ValidationException::withMessages([
                'fecha_fin' => "La fecha de fin ({$fechaFin}) no puede ser anterior a la fecha de inicio ({$inicio}).",
            ]);
        }

        $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

        return DB::transaction(function () use ($asignacion, $fechaFin, $motivoLimpio) {
            $asignacion->fill([
                'fecha_fin' => $fechaFin,
                'motivo' => $motivoLimpio ?? $asignacion->motivo,
            ]);
            $asignacion->save();

            AuditoriaService::registrar(
                'finalizar_asignacion_jefe_taller',
                $asignacion,
                ['fecha_fin' => null],
                ['fecha_fin' => $fechaFin],
                $motivoLimpio,
            );

            return $asignacion->fresh();
        });
    }

    private function asegurarAnioEditable(int $anioEscolarId): AnioEscolar
    {
        $anio = AnioEscolar::query()->find($anioEscolarId);
        if ($anio === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($anio->estado === 'cerrado') {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden modificar asignaciones en un año escolar cerrado.',
            ]);
        }

        return $anio;
    }
}

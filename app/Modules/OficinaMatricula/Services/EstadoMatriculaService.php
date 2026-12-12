<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EstadoMatriculaService
{
    public const ESTADOS_SALIDA = ['trasladado', 'retirado'];

    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    public function cambiarEstadoSalida(
        Matricula $matricula,
        string $nuevoEstado,
        string $fechaSalida,
        string $motivo,
    ): Matricula {
        if ($this->anioEscolarService->estaCerrado((int) $matricula->anio_escolar_id)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden registrar traslados ni retiros en un año escolar cerrado.',
            ]);
        }

        if (! in_array($nuevoEstado, self::ESTADOS_SALIDA, true)) {
            throw ValidationException::withMessages([
                'estado' => 'El nuevo estado debe ser trasladado o retirado.',
            ]);
        }

        if ($matricula->estaAnulada()) {
            throw ValidationException::withMessages([
                'estado' => 'No se puede trasladar ni retirar una matrícula anulada.',
            ]);
        }

        $motivoLimpio = trim($motivo);
        if ($motivoLimpio === '') {
            throw ValidationException::withMessages([
                'motivo' => 'El motivo del traslado o retiro es obligatorio.',
            ]);
        }

        return DB::transaction(function () use ($matricula, $nuevoEstado, $fechaSalida, $motivoLimpio) {
            $estadoAnterior = (string) $matricula->estado;

            $matricula->fill([
                'estado' => $nuevoEstado,
            ]);
            $matricula->save();

            $estudiante = $matricula->estudiante;
            if ($estudiante !== null) {
                $estudiante->fill([
                    'estado' => $nuevoEstado,
                    'fecha_salida' => $fechaSalida,
                    'motivo_salida' => $motivoLimpio,
                ]);
                $estudiante->save();
            }

            AuditoriaService::registrar(
                "matricula_{$nuevoEstado}",
                $matricula,
                ['estado' => $estadoAnterior],
                ['estado' => $nuevoEstado, 'fecha_salida' => $fechaSalida],
                $motivoLimpio,
            );

            return $matricula->fresh('estudiante.apoderado');
        });
    }
}

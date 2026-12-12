<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class InscripcionTallerService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly GenerarPagosTallerService $generarPagos,
    ) {}

    /**
     * Asigna taller inicial (primera_asignacion) a ingresantes de 1ro o traslados sin historial
     * y genera sus filas en pagos_estudiante con foto del monto vigente.
     *
     * @param  array<string, mixed>  $datos
     */
    public function asignarInicial(array $datos, int $usuarioId): InscripcionTaller
    {
        $anioId = (int) ($datos['anio_escolar_id'] ?? 0);
        $estudianteId = (int) ($datos['estudiante_id'] ?? 0);
        $tallerId = (int) ($datos['taller_id'] ?? 0);
        $fechaAsignacion = isset($datos['fecha_asignacion']) && trim((string) $datos['fecha_asignacion']) !== ''
            ? trim((string) $datos['fecha_asignacion'])
            : now()->toDateString();

        if ($this->anioEscolarService->obtener($anioId) === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden asignar talleres en un año escolar cerrado.',
            ]);
        }

        $talleresActivos = collect($this->talleresCatalogo->talleresActivos())->keyBy('id');
        if (! $talleresActivos->has($tallerId)) {
            throw ValidationException::withMessages([
                'taller_id' => 'Seleccione un taller activo válido.',
            ]);
        }

        $matriculaInfo = $this->estudiantesLookup->matriculaDe($estudianteId, $anioId);
        if ($matriculaInfo === null) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante no cuenta con una matrícula registrada (no anulada) en el año escolar seleccionado.',
            ]);
        }

        $existente = InscripcionTaller::query()
            ->where('estudiante_id', $estudianteId)
            ->where('anio_escolar_id', $anioId)
            ->first();

        if ($existente !== null && $existente->taller_id !== null) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante ya tiene un taller asignado en este año escolar. Utilice Cambio de Taller si requiere modificarlo.',
            ]);
        }

        return DB::transaction(function () use ($existente, $matriculaInfo, $estudianteId, $anioId, $tallerId, $usuarioId, $fechaAsignacion) {
            if ($existente !== null) {
                $existente->fill([
                    'matricula_id' => (int) $matriculaInfo['matricula_id'],
                    'taller_id' => $tallerId,
                    'origen' => 'primera_asignacion',
                    'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                    'fecha_asignacion' => $fechaAsignacion,
                ])->save();
                $inscripcion = $existente->fresh();
            } else {
                $inscripcion = InscripcionTaller::create([
                    'matricula_id' => (int) $matriculaInfo['matricula_id'],
                    'estudiante_id' => $estudianteId,
                    'anio_escolar_id' => $anioId,
                    'taller_id' => $tallerId,
                    'origen' => 'primera_asignacion',
                    'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                    'fecha_asignacion' => $fechaAsignacion,
                ]);
            }

            $pagos = $this->generarPagos->sincronizarParaInscripcion($inscripcion);

            AuditoriaService::registrar(
                'asignar_taller_inicial',
                $inscripcion,
                null,
                [
                    'estudiante_id' => $estudianteId,
                    'anio_escolar_id' => $anioId,
                    'taller_id' => $tallerId,
                    'conceptos_generados' => count($pagos),
                ],
            );

            return $inscripcion;
        });
    }
}

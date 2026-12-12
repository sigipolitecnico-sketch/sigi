<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\OficinaMatricula\Contracts\CambioSeccionService;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CambiarTallerService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly CambioSeccionService $cambioSeccionService,
        private readonly GenerarPagosTallerService $generarPagos,
    ) {}

    /**
     * Ejecuta el cambio de taller registrando historial en cambios_taller (soloAgregar),
     * sincronizando seccion en el mismo grado via CambioSeccionService (si aplica)
     * y reutilizando filas en pagos_estudiante si retorna a un taller previo del mismo anio escolar
     * (sin transferencia automatica de cuotas).
     *
     * @param  array<string, mixed>  $datos
     */
    public function cambiar(InscripcionTaller $inscripcion, array $datos, int $usuarioId): InscripcionTaller
    {
        $anioId = (int) $inscripcion->anio_escolar_id;
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden ejecutar cambios de taller en un año escolar cerrado.',
            ]);
        }

        $tallerOrigenId = (int) ($inscripcion->taller_id ?? 0);
        $tallerDestinoId = (int) ($datos['taller_destino_id'] ?? 0);
        $motivo = trim((string) ($datos['motivo'] ?? ''));
        $fechaCambio = isset($datos['fecha_cambio']) && trim((string) $datos['fecha_cambio']) !== ''
            ? trim((string) $datos['fecha_cambio'])
            : now()->toDateString();
        $nuevaSeccionId = isset($datos['seccion_destino_id']) && is_numeric($datos['seccion_destino_id']) && (int) $datos['seccion_destino_id'] > 0
            ? (int) $datos['seccion_destino_id']
            : null;

        if ($motivo === '') {
            throw ValidationException::withMessages([
                'motivo' => 'El motivo del cambio de taller es obligatorio.',
            ]);
        }

        if ($tallerDestinoId <= 0 || $tallerDestinoId === $tallerOrigenId) {
            throw ValidationException::withMessages([
                'taller_destino_id' => 'Seleccione un taller de destino distinto al taller actual.',
            ]);
        }

        $talleresActivos = collect($this->talleresCatalogo->talleresActivos())->keyBy('id');
        if (! $talleresActivos->has($tallerDestinoId)) {
            throw ValidationException::withMessages([
                'taller_destino_id' => 'El taller de destino debe estar activo.',
            ]);
        }

        $matriculas = $this->estudiantesLookup->matriculasPorIds([(int) $inscripcion->matricula_id]);
        $matriculaActual = $matriculas[(int) $inscripcion->matricula_id] ?? null;

        if ($matriculaActual === null || $matriculaActual['estado'] === 'anulada') {
            throw ValidationException::withMessages([
                'inscripcion_id' => 'No se puede cambiar de taller una matrícula anulada.',
            ]);
        }

        $seccionOrigenId = (int) $matriculaActual['seccion_id'];

        return DB::transaction(function () use (
            $inscripcion,
            $tallerOrigenId,
            $tallerDestinoId,
            $seccionOrigenId,
            $nuevaSeccionId,
            $fechaCambio,
            $motivo,
            $usuarioId
        ) {
            $seccionDestinoFinalId = $seccionOrigenId;

            if ($nuevaSeccionId !== null && $nuevaSeccionId !== $seccionOrigenId) {
                $this->cambioSeccionService->cambiarSeccion(
                    matriculaId: (int) $inscripcion->matricula_id,
                    nuevaSeccionId: $nuevaSeccionId,
                    motivo: $motivo,
                    usuarioId: $usuarioId,
                );
                $seccionDestinoFinalId = $nuevaSeccionId;
            }

            $inscripcion->fill([
                'taller_id' => $tallerDestinoId,
                'origen' => $tallerOrigenId > 0 ? 'cambio' : 'primera_asignacion',
                'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                'fecha_asignacion' => $fechaCambio,
            ]);
            $inscripcion->save();

            // Sincroniza/reutiliza filas de pagos_estudiante del taller destino
            $this->generarPagos->sincronizarParaInscripcion(
                $inscripcion,
                reactivarTransferidos: true,
            );

            $cambio = null;
            if ($tallerOrigenId > 0) {
                $cambio = CambioTaller::create([
                    'inscripcion_id' => (int) $inscripcion->id,
                    'taller_origen_id' => $tallerOrigenId,
                    'taller_destino_id' => $tallerDestinoId,
                    'seccion_origen_id' => $seccionOrigenId,
                    'seccion_destino_id' => $seccionDestinoFinalId,
                    'fecha_cambio' => $fechaCambio,
                    'motivo' => $motivo,
                    'transferencia_cuota' => false,
                    'registrado_por' => $usuarioId,
                    'creado_en' => now(),
                ]);
            }

            AuditoriaService::registrar(
                'cambiar_taller_estudiante',
                $inscripcion,
                [
                    'taller_id' => $tallerOrigenId > 0 ? $tallerOrigenId : null,
                    'seccion_id' => $seccionOrigenId,
                ],
                [
                    'taller_id' => $tallerDestinoId,
                    'seccion_id' => $seccionDestinoFinalId,
                    'cambio_taller_id' => $cambio !== null ? (int) $cambio->id : null,
                    'transferencia_cuota' => false,
                ],
                $motivo,
            );

            return $inscripcion->fresh();
        });
    }
}

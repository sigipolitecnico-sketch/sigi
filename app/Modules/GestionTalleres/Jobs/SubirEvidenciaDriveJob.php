<?php

namespace App\Modules\GestionTalleres\Jobs;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\AlmacenamientoEvidenciaDriveService;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;
use Throwable;

final class SubirEvidenciaDriveJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;

    /** Espera progresiva entre reintentos para no saturar logs ni CPU si Drive falla. */
    public array $backoff = [60, 300, 900];

    public int $timeout = 180;

    public function __construct(
        public readonly int $pagoEstudianteId,
        public readonly string $tempPathEsperado,
    ) {}

    public function handle(
        AlmacenamientoEvidenciaDriveService $almacenamientoDrive,
        AnioEscolarService $anioEscolarService,
        TalleresCatalogoService $talleresCatalogo,
        EstudiantesLookupService $estudiantesLookup,
    ): void {
        if ($this->pagoEstudianteId <= 0 || trim($this->tempPathEsperado) === '') {
            return;
        }

        $pago = PagoEstudiante::query()->with(['inscripcion', 'concepto'])->find($this->pagoEstudianteId);
        if ($pago === null || (! $pago->es_pago_anio_anterior && $pago->inscripcion === null)) {
            return;
        }

        $disco = Storage::disk('local');
        if (! $disco->exists($this->tempPathEsperado)) {
            if ($pago->evidencia_temp_path === $this->tempPathEsperado && $pago->evidencia_drive_id === null) {
                $pago->evidencia_estado = 'error_subida';
                $pago->save();
            }

            return;
        }

        $seccion = null;
        if ($pago->es_pago_anio_anterior) {
            $anioId = (int) ($pago->anio_recaudacion_id ?? 0);
            $anioInfo = $anioId > 0 ? $anioEscolarService->obtener($anioId) : null;
            $anioNumero = (int) ($anioInfo['anio'] ?? $pago->anio_correspondiente ?? date('Y'));
            $tallerId = $pago->taller_correspondiente_id !== null ? (int) $pago->taller_correspondiente_id : null;
            $tallerInfo = $tallerId !== null ? ($talleresCatalogo->talleresPorIds([$tallerId])[$tallerId] ?? null) : null;
            $codigoTaller = (string) ($tallerInfo['codigo'] ?? 'ANIOS_ANTERIORES');
            $nombreTaller = isset($tallerInfo['nombre']) ? (string) $tallerInfo['nombre'] : 'Regularización Años Anteriores';
            $estudianteId = (int) ($pago->estudiante_id ?? 0);
        } else {
            // Prioriza el taller y anio del concepto de pago para resistir cambios de taller en vuelo
            $anioId = (int) ($pago->concepto?->anio_escolar_id ?: $pago->inscripcion->anio_escolar_id);
            $tallerId = (int) ($pago->concepto?->taller_id ?: $pago->inscripcion->taller_id);

            $anioInfo = $anioEscolarService->obtener($anioId);
            $anioNumero = (int) ($anioInfo['anio'] ?? date('Y'));

            $tallerInfo = $talleresCatalogo->talleresPorIds([$tallerId])[$tallerId] ?? null;
            $codigoTaller = (string) ($tallerInfo['codigo'] ?? "T{$tallerId}");
            $nombreTaller = isset($tallerInfo['nombre']) ? (string) $tallerInfo['nombre'] : null;

            $estudianteId = (int) $pago->inscripcion->estudiante_id;
            $matricula = $estudiantesLookup->matriculaDe($estudianteId, $anioId);
            $seccion = $matricula !== null ? trim($matricula['grado'].' '.$matricula['seccion']) : null;
        }
        $fichaEstudiante = $estudianteId > 0
            ? ($estudiantesLookup->estudiantes([$estudianteId])[$estudianteId] ?? null)
            : null;

        try {
            $driveId = $almacenamientoDrive->subirDesdeTemporal(
                pago: $pago,
                tempPath: $this->tempPathEsperado,
                anio: $anioNumero,
                codigoTaller: $codigoTaller,
                tallerId: $tallerId,
                nombreTaller: $nombreTaller,
                estudiante: $fichaEstudiante,
                seccion: $seccion,
            );

            // Actualiza el pago si este temporal sigue siendo la evidencia vigente del registro
            $pago->refresh();
            if ($pago->evidencia_temp_path === $this->tempPathEsperado) {
                $pago->fill([
                    'evidencia_drive_id' => $driveId,
                    'evidencia_estado' => 'sincronizado',
                    'evidencia_temp_path' => null,
                ]);
                $pago->save();
            }

            // Limpieza obligatoria del archivo temporal en el VPS tras sincronizar
            $disco->delete($this->tempPathEsperado);
        } catch (Throwable $e) {
            $pago->refresh();
            if ($pago->evidencia_temp_path === $this->tempPathEsperado) {
                $pago->evidencia_estado = 'error_subida';
                $pago->save();
            }

            throw $e;
        }
    }

    public function failed(?Throwable $exception): void
    {
        $pago = PagoEstudiante::query()->find($this->pagoEstudianteId);
        if ($pago !== null && $pago->evidencia_temp_path === $this->tempPathEsperado) {
            $pago->evidencia_estado = 'error_subida';
            $pago->save();
        }
    }
}

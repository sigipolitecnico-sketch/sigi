<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Jobs\SubirEvidenciaDriveJob;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Edición de un pago de año anterior (solo Subdirectora) mientras el año en que se registró siga abierto.
 * Si se adjunta un voucher nuevo, el anterior no se borra: su ubicación queda en audit_log.
 */
final class EditarPagoAnioAnteriorService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly DatosPagoAnioAnteriorService $datosPago,
        private readonly PagosEstudianteService $pagosService,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function editar(PagoEstudiante $pago, array $datos, ?UploadedFile $evidencia = null): PagoEstudiante
    {
        if (! $pago->es_pago_anio_anterior) {
            throw ValidationException::withMessages(['pago' => 'Solo se editan aquí los pagos de años anteriores.']);
        }

        if ($pago->estado === 'anulado') {
            throw ValidationException::withMessages(['pago' => 'Esta cuota está anulada: ya no se puede editar.']);
        }

        $anioId = (int) $pago->anio_recaudacion_id;
        $anio = $this->anioEscolarService->obtener($anioId);
        if ($anio === null || $this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año en que se registró este pago está cerrado: ya no se puede editar.',
            ]);
        }

        $n = $this->datosPago->normalizar($datos, (int) $anio['anio']);

        $editado = DB::transaction(function () use ($pago, $n) {
            $antes = $pago->only([
                'anio_correspondiente', 'grado_correspondiente_id', 'taller_correspondiente_id', 'concepto_libre_nombre',
                'monto', 'monto_pagado', 'estado', 'voucher_numero', 'nota', 'cuenta_en_estadisticas', 'evidencia_drive_id',
            ]);
            $antes['voucher_fecha'] = $pago->voucher_fecha?->toDateString();

            $pago->fill([
                'anio_correspondiente' => $n['anio_correspondiente'],
                'grado_correspondiente_id' => $n['grado_correspondiente_id'],
                'taller_correspondiente_id' => $n['taller_correspondiente_id'],
                'concepto_libre_nombre' => $n['concepto_libre_nombre'],
                'monto' => number_format($n['monto_cuota'], 2, '.', ''),
                'monto_pagado' => $n['monto_pagado'] > 0 ? number_format($n['monto_pagado'], 2, '.', '') : null,
                'estado' => $n['estado'],
                'voucher_fecha' => $n['voucher_fecha'],
                'voucher_numero' => $n['voucher_numero'],
                'nota' => $n['nota'],
                'cuenta_en_estadisticas' => $n['cuenta_en_estadisticas'],
            ])->save();

            AuditoriaService::registrar('editar_pago_anio_anterior', $pago, $antes, $n, null);

            return $pago;
        });

        if ($evidencia !== null) {
            $tempPath = $this->pagosService->guardarEvidenciaTemporal($evidencia, $anioId, (int) $editado->id);
            $editado->fill([
                'evidencia_drive_id' => null,
                'evidencia_nombre' => Str::limit($evidencia->getClientOriginalName() ?: basename($tempPath), 180, ''),
                'evidencia_mime' => Str::limit($evidencia->getMimeType() ?: 'application/octet-stream', 60, ''),
                'evidencia_estado' => 'pendiente_subida',
                'evidencia_temp_path' => $tempPath,
            ])->save();

            SubirEvidenciaDriveJob::dispatch((int) $editado->id, $tempPath);
        }

        return $editado->refresh();
    }
}

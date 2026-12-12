<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Jobs\SubirEvidenciaDriveJob;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PagosEstudianteService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly DatosPagoAnioAnteriorService $datosPagoAnioAnterior,
        private readonly ArchivarEvidenciaRevertidaService $archivarEvidencia,
    ) {}

    /**
     * Registra un pago pendiente o completa/abona un pago parcial (Modo Individual, Lote Masivo o Regularizacion en anio cerrado por Subdirectora).
     * Unico campo obligatorio: monto_pagado > 0 (voucher_numero, voucher_fecha, nota y evidencia son opcionales).
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrar(PagoEstudiante $pago, array $datos, ?UploadedFile $evidencia = null): PagoEstudiante
    {
        $pago->loadMissing(['inscripcion', 'concepto']);
        $inscripcion = $pago->inscripcion;
        $concepto = $pago->concepto;

        if ($inscripcion === null || $concepto === null) {
            throw ValidationException::withMessages([
                'pago' => 'El registro de pago no está vinculado a una inscripción válida.',
            ]);
        }

        if ((int) $concepto->taller_id !== (int) $inscripcion->taller_id) {
            throw ValidationException::withMessages([
                'pago' => 'Este concepto pertenece a un taller distinto al taller actual del estudiante.',
            ]);
        }

        if (! in_array($pago->estado, ['deuda', 'parcial'], true)) {
            throw ValidationException::withMessages([
                'pago' => 'Este concepto ya registra el pago completo. Utilice la opción de Corregir o adjuntar voucher.',
            ]);
        }

        $anioId = (int) $inscripcion->anio_escolar_id;
        $esAnioCerrado = $this->anioEscolarService->estaCerrado($anioId);

        if ($esAnioCerrado && Auth::user()?->can('talleres.pagos.regularizar_cerrado') !== true) {
            abort(403, 'Solo la Subdirectora de Talleres puede regularizar saldos pendientes en un año escolar cerrado.');
        }

        $esParcialPrevio = $pago->estado === 'parcial';
        $montoBase = round((float) $pago->monto, 2);

        if (array_key_exists('abono_adicional', $datos) && $datos['abono_adicional'] !== null && $datos['abono_adicional'] !== '') {
            $abonoAdicional = round((float) $datos['abono_adicional'], 2);
            if ($abonoAdicional <= 0) {
                throw ValidationException::withMessages([
                    'abono_adicional' => 'El abono adicional debe ser mayor a S/ 0.00.',
                ]);
            }
            $montoPagado = round((float) ($pago->monto_pagado ?? 0) + $abonoAdicional, 2);
        } elseif (array_key_exists('monto_pagado', $datos) && $datos['monto_pagado'] !== null && $datos['monto_pagado'] !== '') {
            $montoPagado = round((float) $datos['monto_pagado'], 2);
        } else {
            $montoPagado = $montoBase;
        }

        if ($montoPagado < 0 || ($montoBase > 0.0 && $montoPagado <= 0.0)) {
            throw ValidationException::withMessages([
                'monto_pagado' => 'El monto pagado debe ser mayor a S/ 0.00 (para volver a deuda utilice la opción Revertir).',
            ]);
        }

        if ($esAnioCerrado && $esParcialPrevio && $montoPagado < round((float) ($pago->monto_pagado ?? 0), 2)) {
            throw ValidationException::withMessages([
                'monto_pagado' => 'En un año escolar cerrado no se puede disminuir el monto ya abonado previamente.',
            ]);
        }

        $nuevoEstado = PagoEstudiante::resolverEstadoPorMonto($montoBase, $montoPagado);

        $voucherNumeroFinal = array_key_exists('voucher_numero', $datos)
            ? (trim((string) ($datos['voucher_numero'] ?? '')) !== '' ? trim((string) $datos['voucher_numero']) : null)
            : ($esParcialPrevio ? $pago->voucher_numero : null);

        $voucherFechaFinal = array_key_exists('voucher_fecha', $datos)
            ? (trim((string) ($datos['voucher_fecha'] ?? '')) !== '' ? trim((string) $datos['voucher_fecha']) : null)
            : ($esParcialPrevio ? $pago->voucher_fecha?->toDateString() : null);

        $nota = array_key_exists('nota', $datos)
            ? (trim((string) ($datos['nota'] ?? '')) !== '' ? trim((string) $datos['nota']) : null)
            : ($esParcialPrevio ? $pago->nota : null);

        $tempPath = $evidencia !== null
            ? $this->guardarEvidenciaTemporal($evidencia, $anioId, (int) $pago->id)
            : null;

        $tempAnteriorPendiente = $evidencia !== null ? $pago->evidencia_temp_path : null;

        $actualizado = DB::transaction(function () use (
            $pago,
            $nuevoEstado,
            $voucherNumeroFinal,
            $voucherFechaFinal,
            $montoPagado,
            $esAnioCerrado,
            $evidencia,
            $tempPath,
            $nota
        ) {
            $antes = [
                'estado' => $pago->estado,
                'voucher_numero' => $pago->voucher_numero,
                'voucher_fecha' => $pago->voucher_fecha?->toDateString(),
                'monto_pagado' => $pago->monto_pagado !== null ? (string) $pago->monto_pagado : null,
                'evidencia_drive_id' => $pago->evidencia_drive_id,
                'evidencia_nombre' => $pago->evidencia_nombre,
                'nota' => $pago->nota,
            ];

            $regularizadoCerrado = $esAnioCerrado || (bool) $pago->regularizado_en_anio_cerrado;

            $atributos = [
                'estado' => $nuevoEstado,
                'voucher_numero' => $voucherNumeroFinal,
                'voucher_fecha' => $voucherFechaFinal,
                'monto_pagado' => number_format($montoPagado, 2, '.', ''),
                'regularizado_en_anio_cerrado' => $regularizadoCerrado,
                'nota' => $nota,
            ];

            if ($evidencia !== null && $tempPath !== null) {
                $atributos['evidencia_drive_id'] = null;
                $atributos['evidencia_nombre'] = Str::limit($evidencia->getClientOriginalName() ?: basename($tempPath), 180, '');
                $atributos['evidencia_mime'] = Str::limit($evidencia->getMimeType() ?: 'application/octet-stream', 60, '');
                $atributos['evidencia_estado'] = 'pendiente_subida';
                $atributos['evidencia_temp_path'] = $tempPath;
            }

            $pago->fill($atributos);
            $pago->save();

            AuditoriaService::registrar(
                $esAnioCerrado ? 'regularizar_pago_anio_cerrado' : 'registrar_pago_taller',
                $pago,
                $antes,
                [
                    'estado' => $nuevoEstado,
                    'voucher_numero' => $voucherNumeroFinal,
                    'voucher_fecha' => $voucherFechaFinal,
                    'monto_pagado' => number_format($montoPagado, 2, '.', ''),
                    'saldo_pendiente' => number_format($pago->saldoPendiente(), 2, '.', ''),
                    'regularizado_en_anio_cerrado' => $regularizadoCerrado,
                    'con_evidencia' => $tempPath !== null,
                ],
                $nota,
            );

            return $pago->fresh();
        });

        if ($tempAnteriorPendiente !== null && $tempAnteriorPendiente !== $tempPath) {
            Storage::disk('local')->delete($tempAnteriorPendiente);
        }

        if ($tempPath !== null) {
            SubirEvidenciaDriveJob::dispatch((int) $actualizado->id, $tempPath);
        }

        return $actualizado;
    }

    /**
     * Corrige datos del comprobante, recalcula el estado ('parcial' vs 'pagado'), adjunta voucher faltante
     * o reemplaza el voucher en un anio escolar ACTIVO.
     * Unico campo obligatorio: monto_pagado. Motivo, N.o de voucher y fecha son opcionales.
     * Preserva siempre el evidencia_drive_id anterior en audit_log sin borrarlo de Google Drive.
     *
     * @param  array<string, mixed>  $datos
     */
    public function corregir(PagoEstudiante $pago, array $datos, ?UploadedFile $nuevaEvidencia = null): PagoEstudiante
    {
        $pago->loadMissing(['inscripcion', 'concepto']);
        $inscripcion = $pago->inscripcion;

        if ($inscripcion === null) {
            throw ValidationException::withMessages([
                'pago' => 'El pago indicado no tiene inscripción asociada.',
            ]);
        }

        $anioId = (int) $inscripcion->anio_escolar_id;
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'En un año escolar cerrado está prohibido corregir o reemplazar pagos existentes.',
            ]);
        }

        if (! in_array($pago->estado, ['parcial', 'pagado'], true)) {
            throw ValidationException::withMessages([
                'pago' => 'Solo se pueden corregir comprobantes cuyo estado actual sea parcial o pagado.',
            ]);
        }

        $motivoRaw = trim((string) ($datos['motivo'] ?? ''));
        $motivo = $motivoRaw !== '' ? $motivoRaw : null;

        $voucherNumeroFinal = array_key_exists('voucher_numero', $datos)
            ? (trim((string) ($datos['voucher_numero'] ?? '')) !== '' ? trim((string) $datos['voucher_numero']) : null)
            : $pago->voucher_numero;

        $voucherFechaFinal = array_key_exists('voucher_fecha', $datos)
            ? (trim((string) ($datos['voucher_fecha'] ?? '')) !== '' ? trim((string) $datos['voucher_fecha']) : null)
            : $pago->voucher_fecha?->toDateString();

        $montoBase = round((float) $pago->monto, 2);
        $montoPagado = array_key_exists('monto_pagado', $datos) && $datos['monto_pagado'] !== null && $datos['monto_pagado'] !== ''
            ? round((float) $datos['monto_pagado'], 2)
            : round((float) ($pago->monto_pagado ?? $pago->monto), 2);

        $nota = array_key_exists('nota', $datos)
            ? (trim((string) ($datos['nota'] ?? '')) !== '' ? trim((string) $datos['nota']) : null)
            : $pago->nota;

        if ($montoPagado < 0 || ($montoBase > 0.0 && $montoPagado <= 0.0)) {
            throw ValidationException::withMessages([
                'monto_pagado' => 'El monto pagado debe ser mayor a S/ 0.00 (para volver a deuda utilice la opción Revertir).',
            ]);
        }

        $nuevoEstado = PagoEstudiante::resolverEstadoPorMonto($montoBase, $montoPagado);

        $nuevoTempPath = $nuevaEvidencia !== null
            ? $this->guardarEvidenciaTemporal($nuevaEvidencia, $anioId, (int) $pago->id)
            : null;

        $tempAnteriorPendiente = $nuevaEvidencia !== null ? $pago->evidencia_temp_path : null;

        $actualizado = DB::transaction(function () use (
            $pago,
            $nuevoEstado,
            $voucherNumeroFinal,
            $voucherFechaFinal,
            $montoPagado,
            $nota,
            $motivo,
            $nuevaEvidencia,
            $nuevoTempPath
        ) {
            $antes = [
                'estado' => $pago->estado,
                'voucher_numero' => $pago->voucher_numero,
                'voucher_fecha' => $pago->voucher_fecha?->toDateString(),
                'monto_pagado' => $pago->monto_pagado !== null ? (string) $pago->monto_pagado : null,
                'evidencia_drive_id' => $pago->evidencia_drive_id,
                'evidencia_nombre' => $pago->evidencia_nombre,
                'evidencia_estado' => $pago->evidencia_estado,
                'nota' => $pago->nota,
            ];

            $atributos = [
                'estado' => $nuevoEstado,
                'voucher_numero' => $voucherNumeroFinal,
                'voucher_fecha' => $voucherFechaFinal,
                'monto_pagado' => number_format($montoPagado, 2, '.', ''),
                'nota' => $nota,
            ];

            // Prohibido eliminar en Google Drive ni en evidencias_local el voucher previo;
            // su evidencia_drive_id anterior queda preservado en $antes dentro de audit_log.
            if ($nuevaEvidencia !== null && $nuevoTempPath !== null) {
                $atributos['evidencia_drive_id'] = null;
                $atributos['evidencia_nombre'] = Str::limit($nuevaEvidencia->getClientOriginalName() ?: basename($nuevoTempPath), 180, '');
                $atributos['evidencia_mime'] = Str::limit($nuevaEvidencia->getMimeType() ?: 'application/octet-stream', 60, '');
                $atributos['evidencia_estado'] = 'pendiente_subida';
                $atributos['evidencia_temp_path'] = $nuevoTempPath;
            }

            $pago->fill($atributos);
            $pago->save();

            AuditoriaService::registrar(
                $nuevaEvidencia !== null ? 'reemplazar_voucher_pago' : 'corregir_voucher_pago',
                $pago,
                $antes,
                [
                    'estado' => $nuevoEstado,
                    'voucher_numero' => $voucherNumeroFinal,
                    'voucher_fecha' => $voucherFechaFinal,
                    'monto_pagado' => number_format($montoPagado, 2, '.', ''),
                    'saldo_pendiente' => number_format($pago->saldoPendiente(), 2, '.', ''),
                    'evidencia_reemplazada' => $nuevaEvidencia !== null,
                    'evidencia_nombre' => $pago->evidencia_nombre,
                    'nota' => $nota,
                ],
                $motivo,
            );

            return $pago->fresh();
        });

        if ($tempAnteriorPendiente !== null && $tempAnteriorPendiente !== $nuevoTempPath) {
            Storage::disk('local')->delete($tempAnteriorPendiente);
        }

        if ($nuevoTempPath !== null) {
            SubirEvidenciaDriveJob::dispatch((int) $actualizado->id, $nuevoTempPath);
        }

        return $actualizado;
    }

    /**
     * Revierte un pago de 'parcial' o 'pagado' a 'deuda' en un anio escolar ACTIVO con motivo obligatorio.
     * El voucher NO se borra: se desvincula del pago y se mueve a la carpeta Revertidos/{Anio}
     * (en Google Drive o en el servidor); la ubicacion nueva queda en audit_log.
     */
    public function revertirADeuda(PagoEstudiante $pago, string $motivo): PagoEstudiante
    {
        $pago->loadMissing('inscripcion');
        $inscripcion = $pago->inscripcion;

        if ($inscripcion === null) {
            throw ValidationException::withMessages([
                'pago' => 'El pago indicado no tiene inscripción asociada.',
            ]);
        }

        $anioId = (int) $inscripcion->anio_escolar_id;
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'En un año escolar cerrado está prohibido revertir pagos registrados.',
            ]);
        }

        if (! in_array($pago->estado, ['parcial', 'pagado'], true)) {
            throw ValidationException::withMessages([
                'pago' => 'Solo se pueden revertir conceptos que se encuentren con abono parcial o pagados.',
            ]);
        }

        $motivoLimpio = trim($motivo);
        if ($motivoLimpio === '') {
            throw ValidationException::withMessages([
                'motivo' => 'El motivo de la reversión a deuda es obligatorio.',
            ]);
        }

        $tempPendiente = $pago->evidencia_temp_path;
        $evidenciaGuardada = $pago->evidencia_drive_id;
        $nombreEvidencia = $pago->evidencia_nombre;
        $anioNumero = (int) ($this->anioEscolarService->obtener($anioId)['anio'] ?? date('Y'));

        $revertido = DB::transaction(function () use ($pago, $motivoLimpio) {
            $antes = [
                'estado' => $pago->estado,
                'voucher_numero' => $pago->voucher_numero,
                'voucher_fecha' => $pago->voucher_fecha?->toDateString(),
                'monto_pagado' => $pago->monto_pagado !== null ? (string) $pago->monto_pagado : null,
                'evidencia_drive_id' => $pago->evidencia_drive_id,
                'evidencia_nombre' => $pago->evidencia_nombre,
                'nota' => $pago->nota,
            ];

            $pago->fill([
                'estado' => 'deuda',
                'voucher_numero' => null,
                'voucher_fecha' => null,
                'monto_pagado' => null,
                'regularizado_en_anio_cerrado' => false,
                'evidencia_drive_id' => null,
                'evidencia_nombre' => null,
                'evidencia_mime' => null,
                'evidencia_estado' => null,
                'evidencia_temp_path' => null,
                'nota' => null,
            ]);
            $pago->save();

            AuditoriaService::registrar(
                'revertir_pago_a_deuda',
                $pago,
                $antes,
                ['estado' => 'deuda'],
                $motivoLimpio,
            );

            return $pago->fresh();
        });

        $ubicacion = $this->archivarEvidencia->archivar($evidenciaGuardada, $tempPendiente, $anioNumero, $nombreEvidencia);
        if ($ubicacion !== null) {
            AuditoriaService::registrar(
                'archivar_voucher_revertido',
                $revertido,
                ['evidencia_drive_id' => $evidenciaGuardada, 'evidencia_temp_path' => $tempPendiente],
                ['ubicacion_revertidos' => $ubicacion],
                'Voucher movido a la carpeta Revertidos al revertir el pago',
            );
        }

        return $revertido;
    }

    /**
     * Registra un pago individual puntual correspondiente a un anio pasado en la ficha de un estudiante,
     * sin necesidad de abrir otro anio escolar ni crear conceptos masivos.
     * El movimiento se contabiliza dentro del Total Recaudado del anio activo ($anioRecaudacionId)
     * e identifica claramente que regulariza un anio anterior ($anioCorrespondiente).
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrarPagoAnioAnterior(
        int $estudianteId,
        int $anioRecaudacionId,
        array $datos,
        ?UploadedFile $evidencia = null,
    ): PagoEstudiante {
        $anioRecaudacion = $this->anioEscolarService->obtener($anioRecaudacionId);
        if ($anioRecaudacion === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'Seleccione un año escolar válido en el contexto actual.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioRecaudacionId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'Para registrar un pago puntual de años anteriores, el año escolar actual en sesión debe estar abierto.',
            ]);
        }

        $estudiantes = $this->estudiantesLookup->estudiantes([$estudianteId]);
        if (! isset($estudiantes[$estudianteId])) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante seleccionado no existe.',
            ]);
        }

        $n = $this->datosPagoAnioAnterior->normalizar($datos, (int) $anioRecaudacion['anio']);
        $anioCorrespondiente = $n['anio_correspondiente'];
        $gradoId = $n['grado_correspondiente_id'];
        $tallerId = $n['taller_correspondiente_id'];
        $conceptoNombre = $n['concepto_libre_nombre'];
        $montoPagado = $n['monto_pagado'];
        $montoCuota = $n['monto_cuota'];
        $estado = $n['estado'];
        $voucherFecha = $n['voucher_fecha'];
        $voucherNumero = $n['voucher_numero'];
        $nota = $n['nota'];
        $cuentaEnEstadisticas = $n['cuenta_en_estadisticas'];

        $creado = DB::transaction(function () use (
            $estudianteId,
            $anioRecaudacionId,
            $anioCorrespondiente,
            $gradoId,
            $tallerId,
            $conceptoNombre,
            $montoPagado,
            $montoCuota,
            $estado,
            $voucherFecha,
            $voucherNumero,
            $nota,
            $cuentaEnEstadisticas
        ) {
            $pago = PagoEstudiante::create([
                'inscripcion_id' => null,
                'concepto_pago_id' => null,
                'es_pago_anio_anterior' => true,
                'cuenta_en_estadisticas' => $cuentaEnEstadisticas,
                'estudiante_id' => $estudianteId,
                'anio_recaudacion_id' => $anioRecaudacionId,
                'anio_correspondiente' => $anioCorrespondiente,
                'grado_correspondiente_id' => $gradoId,
                'taller_correspondiente_id' => $tallerId,
                'concepto_libre_nombre' => $conceptoNombre,
                'monto' => number_format($montoCuota, 2, '.', ''),
                'estado' => $estado,
                'voucher_numero' => $voucherNumero,
                'voucher_fecha' => $voucherFecha,
                'monto_pagado' => $montoPagado > 0 ? number_format($montoPagado, 2, '.', '') : null,
                'regularizado_en_anio_cerrado' => false,
                'nota' => $nota,
            ]);

            AuditoriaService::registrar(
                'registrar_pago_anio_anterior',
                $pago,
                null,
                [
                    'estudiante_id' => $estudianteId,
                    'anio_recaudacion_id' => $anioRecaudacionId,
                    'anio_correspondiente' => $anioCorrespondiente,
                    'grado_correspondiente_id' => $gradoId,
                    'taller_correspondiente_id' => $tallerId,
                    'concepto' => $conceptoNombre,
                    'monto' => number_format($montoCuota, 2, '.', ''),
                    'monto_pagado' => number_format($montoPagado, 2, '.', ''),
                    'estado' => $estado,
                    'voucher_fecha' => $voucherFecha,
                    'cuenta_en_estadisticas' => $cuentaEnEstadisticas,
                ],
                $nota,
            );

            return $pago;
        });

        if ($evidencia !== null) {
            $tempPath = $this->guardarEvidenciaTemporal($evidencia, $anioRecaudacionId, (int) $creado->id);
            $creado->fill([
                'evidencia_nombre' => Str::limit($evidencia->getClientOriginalName() ?: basename($tempPath), 180, ''),
                'evidencia_mime' => Str::limit($evidencia->getMimeType() ?: 'application/octet-stream', 60, ''),
                'evidencia_estado' => 'pendiente_subida',
                'evidencia_temp_path' => $tempPath,
            ])->save();

            SubirEvidenciaDriveJob::dispatch((int) $creado->id, $tempPath);
            $creado->refresh();
        }

        return $creado;
    }

    public function guardarEvidenciaTemporal(UploadedFile $archivo, int $anioEscolarId, int $pagoId): string
    {
        $ext = strtolower($archivo->getClientOriginalExtension() ?: $archivo->extension() ?: 'pdf');
        $extSegura = preg_replace('/[^a-z0-9]/', '', $ext) ?: 'pdf';
        $nombre = sprintf('pago_%d_%s.%s', $pagoId, Str::uuid()->toString(), $extSegura);

        $ruta = $archivo->storeAs("evidencias_temp/{$anioEscolarId}", $nombre, 'local');
        if ($ruta === false) {
            throw ValidationException::withMessages([
                'evidencia' => 'No se pudo almacenar temporalmente el archivo de evidencia.',
            ]);
        }

        return $ruta;
    }
}

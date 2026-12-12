<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use Illuminate\Validation\ValidationException;

/**
 * Valida y normaliza los datos de un pago de año anterior (mismas reglas al registrar y al editar).
 */
final class DatosPagoAnioAnteriorService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     * @return array{anio_correspondiente:int, grado_correspondiente_id:int, taller_correspondiente_id:?int, concepto_libre_nombre:string, monto_cuota:float, monto_pagado:float, estado:string, voucher_fecha:?string, voucher_numero:?string, nota:?string, cuenta_en_estadisticas:bool}
     */
    public function normalizar(array $datos, int $anioRecaudacionNumero): array
    {
        $anioActualNumero = $anioRecaudacionNumero;
        $anioCorrespondiente = (int) ($datos['anio_correspondiente'] ?? 0);
        if ($anioCorrespondiente < 1990 || $anioCorrespondiente >= $anioActualNumero) {
            throw ValidationException::withMessages([
                'anio_correspondiente' => "El año correspondiente debe ser anterior al año escolar actual ({$anioActualNumero}).",
            ]);
        }

        $gradoId = (int) ($datos['grado_correspondiente_id'] ?? 0);
        $gradosMapa = collect($this->anioEscolarService->gradosActivos())->keyBy('id');
        if (! $gradosMapa->has($gradoId)) {
            throw ValidationException::withMessages([
                'grado_correspondiente_id' => 'Seleccione un grado válido (1ro a 5to).',
            ]);
        }

        $tallerId = isset($datos['taller_correspondiente_id']) && is_numeric($datos['taller_correspondiente_id']) && (int) $datos['taller_correspondiente_id'] > 0
            ? (int) $datos['taller_correspondiente_id']
            : null;
        if ($tallerId !== null) {
            $tallerInfo = $this->talleresCatalogo->talleresPorIds([$tallerId])[$tallerId] ?? null;
            if ($tallerInfo === null) {
                throw ValidationException::withMessages([
                    'taller_correspondiente_id' => 'El taller técnico seleccionado no existe.',
                ]);
            }
        }

        $conceptoNombre = trim((string) ($datos['concepto_nombre'] ?? ''));
        if ($conceptoNombre === '') {
            $conceptoNombre = 'Cuota de Taller';
        }

        // Monto de la cuota de ese año (si no se indica, es igual a lo pagado) y lo pagado (0 = la debe completa)
        $montoPagado = round((float) ($datos['monto_pagado'] ?? 0), 2);
        $montoCuotaTexto = trim((string) ($datos['monto_cuota'] ?? ''));
        $montoCuota = $montoCuotaTexto !== '' ? round((float) $montoCuotaTexto, 2) : $montoPagado;
        if ($montoCuota <= 0) {
            throw ValidationException::withMessages([
                'monto_cuota' => 'Indique el monto de la cuota de ese año (mayor a S/ 0.00).',
            ]);
        }
        if ($montoPagado < 0 || $montoPagado > $montoCuota) {
            throw ValidationException::withMessages([
                'monto_pagado' => 'Lo pagado no puede ser negativo ni mayor que la cuota (S/ '.number_format($montoCuota, 2).').',
            ]);
        }
        $estado = $montoPagado <= 0 ? 'deuda' : PagoEstudiante::resolverEstadoPorMonto($montoCuota, $montoPagado);

        $voucherFecha = trim((string) ($datos['voucher_fecha'] ?? ''));
        if ($voucherFecha === '') {
            $voucherFecha = $montoPagado > 0 ? now()->toDateString() : null;
        }

        $voucherNumero = isset($datos['voucher_numero']) && trim((string) $datos['voucher_numero']) !== ''
            ? trim((string) $datos['voucher_numero'])
            : null;

        $nota = isset($datos['nota']) && trim((string) $datos['nota']) !== ''
            ? trim((string) $datos['nota'])
            : null;

        if (! array_key_exists('cuenta_en_estadisticas', $datos) || $datos['cuenta_en_estadisticas'] === null || $datos['cuenta_en_estadisticas'] === '') {
            throw ValidationException::withMessages([
                'cuenta_en_estadisticas' => 'Indique si este registro cuenta o no en las estadísticas del año.',
            ]);
        }

        return [
            'anio_correspondiente' => $anioCorrespondiente,
            'grado_correspondiente_id' => $gradoId,
            'taller_correspondiente_id' => $tallerId,
            'concepto_libre_nombre' => $conceptoNombre,
            'monto_cuota' => $montoCuota,
            'monto_pagado' => $montoPagado,
            'estado' => $estado,
            'voucher_fecha' => $voucherFecha,
            'voucher_numero' => $voucherNumero,
            'nota' => $nota,
            'cuenta_en_estadisticas' => filter_var($datos['cuenta_en_estadisticas'], FILTER_VALIDATE_BOOLEAN),
        ];
    }
}

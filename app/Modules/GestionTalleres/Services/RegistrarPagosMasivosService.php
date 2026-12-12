<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

final class RegistrarPagosMasivosService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly PagosEstudianteService $pagosService,
    ) {}

    /**
     * Procesa en lote un conjunto de pagos y/o vouchers de un taller y anio escolar.
     *  - En anio activo: registra cuotas en 'deuda'/'parcial' y actualiza/adjunta voucher en 'pagado' (si posee talleres.pagos.corregir).
     *  - En anio cerrado: permite exclusivamente a la Subdirectora regularizar cuotas en 'deuda' o 'parcial', bloqueando alterar cuotas ya 'pagado'.
     *
     * @param  list<array<string, mixed>>  $items
     * @param  array<int, UploadedFile|null>  $archivosPorIndice
     * @return list<PagoEstudiante>
     */
    public function ejecutar(
        Authorizable&Authenticatable $usuario,
        int $tallerId,
        int $anioEscolarId,
        array $items,
        array $archivosPorIndice = [],
    ): array {
        if ($items === []) {
            throw ValidationException::withMessages([
                'items' => 'Debe incluir al menos un pago en el lote.',
            ]);
        }

        $esAnioCerrado = $this->anioEscolarService->estaCerrado($anioEscolarId);
        if ($esAnioCerrado && ! $usuario->can('talleres.pagos.regularizar_cerrado')) {
            abort(403, 'Solo la Subdirectora de Talleres puede regularizar saldos pendientes en un año escolar cerrado.');
        }

        $pagoIds = array_values(array_unique(array_map(
            fn (array $fila) => (int) ($fila['pago_id'] ?? 0),
            $items,
        )));

        $pagosMapa = PagoEstudiante::query()
            ->with(['inscripcion', 'concepto'])
            ->whereIn('id', $pagoIds)
            ->get()
            ->keyBy('id');

        // 1. Validacion integral previa para evitar guardados parciales inconsistentes
        foreach ($items as $idx => $fila) {
            $pagoId = (int) ($fila['pago_id'] ?? 0);
            /** @var PagoEstudiante|null $pago */
            $pago = $pagosMapa->get($pagoId);

            if ($pago === null || $pago->inscripcion === null || $pago->concepto === null) {
                throw ValidationException::withMessages([
                    "items.{$idx}.pago_id" => 'El registro de pago seleccionado no existe o es inválido.',
                ]);
            }

            if ((int) $pago->inscripcion->taller_id !== $tallerId || (int) $pago->concepto->taller_id !== $tallerId) {
                throw ValidationException::withMessages([
                    "items.{$idx}.pago_id" => 'El registro de pago no pertenece al taller seleccionado.',
                ]);
            }

            if ((int) $pago->inscripcion->anio_escolar_id !== $anioEscolarId) {
                throw ValidationException::withMessages([
                    "items.{$idx}.pago_id" => 'El registro de pago no corresponde al año escolar seleccionado.',
                ]);
            }

            if ($pago->estado === 'transferido') {
                throw ValidationException::withMessages([
                    "items.{$idx}.pago_id" => 'No se puede modificar una cuota transferida por cambio de taller.',
                ]);
            }

            $montoBase = round((float) $pago->monto, 2);
            $montoPagado = round((float) ($fila['monto_pagado'] ?? 0), 2);

            if ($montoPagado < 0 || ($montoBase > 0.0 && $montoPagado <= 0.0)) {
                throw ValidationException::withMessages([
                    "items.{$idx}.monto_pagado" => 'El monto pagado debe ser mayor a S/ 0.00.',
                ]);
            }

            if ($esAnioCerrado) {
                if ($pago->estado === 'pagado') {
                    abort(403, 'En un año escolar cerrado está prohibido modificar cuotas que ya se encontraban pagadas.');
                }

                if ($pago->estado === 'parcial' && $montoPagado < round((float) ($pago->monto_pagado ?? 0), 2)) {
                    throw ValidationException::withMessages([
                        "items.{$idx}.monto_pagado" => 'En un año escolar cerrado no se puede disminuir el monto ya abonado previamente.',
                    ]);
                }

                Gate::forUser($usuario)->authorize('registrar', $pago);
            } else {
                if (in_array($pago->estado, ['deuda', 'parcial'], true)) {
                    Gate::forUser($usuario)->authorize('registrar', $pago);
                } else {
                    Gate::forUser($usuario)->authorize('corregir', $pago);
                }
            }
        }

        // 2. Ejecucion individual reutilizando PagosEstudianteService (auditoria + cola Google Drive)
        $procesados = [];

        foreach ($items as $idx => $fila) {
            /** @var PagoEstudiante $pago */
            $pago = $pagosMapa->get((int) $fila['pago_id']);
            $archivo = $archivosPorIndice[$idx] ?? null;

            $datos = [
                'monto_pagado' => $fila['monto_pagado'],
            ];

            if (array_key_exists('voucher_numero', $fila)) {
                $datos['voucher_numero'] = $fila['voucher_numero'];
            }
            if (array_key_exists('voucher_fecha', $fila)) {
                $datos['voucher_fecha'] = $fila['voucher_fecha'];
            }
            if (array_key_exists('nota', $fila)) {
                $datos['nota'] = $fila['nota'];
            }

            if (in_array($pago->estado, ['deuda', 'parcial'], true)) {
                $procesados[] = $this->pagosService->registrar($pago, $datos, $archivo);
            } else {
                $datos['motivo'] = $archivo !== null
                    ? 'Voucher adjuntado/reemplazado desde Registro Masivo / Lote PDF'
                    : 'Actualización desde Registro Masivo';
                $procesados[] = $this->pagosService->corregir($pago, $datos, $archivo);
            }
        }

        return $procesados;
    }
}

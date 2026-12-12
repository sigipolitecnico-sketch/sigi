<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Anula (sin borrar) una cuota de año anterior registrada por error. Solo Subdirectora y con el año de registro abierto.
 * Queda en el historial como "Anulada" con motivo, fecha y usuario; deja de contar en Deudores y en la recaudación.
 */
final class AnularCuotaAnioAnteriorService
{
    public function __construct(private readonly AnioEscolarService $anioEscolarService) {}

    public function anular(PagoEstudiante $pago, string $motivo, int $usuarioId): PagoEstudiante
    {
        if (! $pago->es_pago_anio_anterior) {
            throw ValidationException::withMessages(['pago' => 'Solo se pueden anular cuotas de años anteriores.']);
        }
        if ($pago->estado === 'anulado') {
            throw ValidationException::withMessages(['pago' => 'Esta cuota ya está anulada.']);
        }
        if ($this->anioEscolarService->estaCerrado((int) $pago->anio_recaudacion_id)) {
            throw ValidationException::withMessages(['pago' => 'El año en que se registró esta cuota está cerrado: ya no se puede anular.']);
        }
        $motivo = trim($motivo);
        if (mb_strlen($motivo) < 3) {
            throw ValidationException::withMessages(['motivo' => 'Escriba el motivo de la anulación.']);
        }

        return DB::transaction(function () use ($pago, $motivo, $usuarioId) {
            $antes = ['estado' => $pago->estado];
            $pago->fill([
                'estado' => 'anulado',
                'anulado_en' => now(),
                'anulado_por' => $usuarioId > 0 ? $usuarioId : null,
                'motivo_anulacion' => $motivo,
            ])->save();

            AuditoriaService::registrar('anular_cuota_anio_anterior', $pago, $antes, ['estado' => 'anulado'], $motivo);

            return $pago;
        });
    }
}

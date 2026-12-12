<?php

namespace App\Modules\GestionTalleres\Console\Commands;

use App\Modules\GestionTalleres\Jobs\SubirEvidenciaDriveJob;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Vuelve a encolar las evidencias de pago que no llegaron a Google Drive.
 *
 * Casos que recupera:
 *  - evidencia_estado = error_subida (Drive caído, sin internet, token vencido...).
 *  - evidencia_estado = pendiente_subida "huérfana": lleva más de N horas sin subir
 *    (por ejemplo, el servicio de cola estaba apagado cuando se registró el pago).
 *
 * Solo reintenta si el archivo temporal sigue en el disco del servidor; el Job ya es
 * idempotente (compara evidencia_temp_path antes de escribir), así que no duplica nada.
 */
final class ReintentarEvidenciasDriveCommand extends Command
{
    protected $signature = 'sigi:reintentar-evidencias
        {--horas=2 : Antigüedad mínima de una evidencia "pendiente_subida" para considerarla atascada}
        {--limite=200 : Máximo de evidencias a reencolar por ejecución}';

    protected $description = 'Reencola las evidencias de pago con error o atascadas para subirlas a Google Drive';

    public function handle(): int
    {
        $horas = max(1, (int) $this->option('horas'));
        $limite = max(1, (int) $this->option('limite'));
        $disco = Storage::disk('local');

        $candidatos = PagoEstudiante::query()
            ->whereNotNull('evidencia_temp_path')
            ->whereNull('evidencia_drive_id')
            ->where(function ($q) use ($horas) {
                $q->where('evidencia_estado', 'error_subida')
                    ->orWhere(function ($q2) use ($horas) {
                        $q2->where('evidencia_estado', 'pendiente_subida')
                            ->where('updated_at', '<', now()->subHours($horas));
                    });
            })
            ->orderBy('id')
            ->limit($limite)
            ->get();

        $reencolados = 0;
        $sinArchivo = 0;

        foreach ($candidatos as $pago) {
            $ruta = (string) $pago->evidencia_temp_path;

            if (! $disco->exists($ruta)) {
                $sinArchivo++;

                continue;
            }

            if ($pago->evidencia_estado !== 'pendiente_subida') {
                $pago->evidencia_estado = 'pendiente_subida';
                $pago->save();
            }

            SubirEvidenciaDriveJob::dispatch((int) $pago->id, $ruta);
            $reencolados++;
        }

        $this->info("Evidencias reencoladas: {$reencolados}. Sin archivo temporal (requieren volver a adjuntar): {$sinArchivo}.");

        return self::SUCCESS;
    }
}

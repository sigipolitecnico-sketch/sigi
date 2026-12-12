<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Shared\Services\GoogleDriveClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Al revertir un pago a deuda, su voucher NO se borra (AGENTS.md): se mueve a la carpeta
 * "{Anio}/Revertidos" donde esté guardado (Google Drive o el servidor) y se devuelve la nueva ubicación.
 * Si el traslado falla (por ejemplo, sin internet), el archivo se queda donde estaba y solo se registra el aviso.
 */
final class ArchivarEvidenciaRevertidaService
{
    private const PREFIJO_LOCAL = 'local:';

    private const CARPETA = 'Revertidos';

    public function __construct(
        private readonly GoogleDriveClient $driveClient,
    ) {}

    public function archivar(?string $evidenciaGuardada, ?string $tempPendiente, int $anio, ?string $nombre = null): ?string
    {
        try {
            // 1. Voucher aún no subido (pendiente en el servidor)
            if ($tempPendiente !== null && Storage::disk('local')->exists($tempPendiente)) {
                $destino = "evidencias_local/{$anio}/".self::CARPETA.'/'.basename($tempPendiente);
                Storage::disk('local')->move($tempPendiente, $destino);

                return 'servidor:'.$destino;
            }

            if ($evidenciaGuardada === null || $evidenciaGuardada === '') {
                return null;
            }

            // 2. Voucher guardado en el servidor (sin Google Drive)
            if (str_starts_with($evidenciaGuardada, self::PREFIJO_LOCAL)) {
                $origen = 'evidencias_local/'.substr($evidenciaGuardada, strlen(self::PREFIJO_LOCAL));
                if (! Storage::disk('local')->exists($origen)) {
                    return null;
                }
                $destino = "evidencias_local/{$anio}/".self::CARPETA.'/'.basename($origen);
                Storage::disk('local')->move($origen, $destino);

                return 'servidor:'.$destino;
            }

            // 3. Voucher en Google Drive
            if (! $this->driveClient->estaConfigurado()) {
                return null;
            }

            $token = $this->driveClient->obtenerAccessToken();
            $raizConfig = trim((string) config('services.google_drive.root_folder_id', ''));
            $raizNombre = trim((string) config('services.google_drive.root_folder_name', 'SIGI_Evidencias')) ?: 'SIGI_Evidencias';
            $raizId = $raizConfig !== '' ? $raizConfig : $this->driveClient->asegurarCarpeta($token, $raizNombre, null);
            // Mismo orden que los vouchers: SIGI_Evidencias / Año / Revertidos
            $anioId = $this->driveClient->asegurarCarpeta($token, (string) $anio, $raizId);
            $revertidosId = $this->driveClient->asegurarCarpeta($token, self::CARPETA, $anioId);

            $this->driveClient->moverArchivo($token, $evidenciaGuardada, $revertidosId);

            return "drive:{$anio}/".self::CARPETA.'/'.($nombre ?? $evidenciaGuardada);
        } catch (Throwable $e) {
            Log::warning('No se pudo mover el voucher revertido a la carpeta Revertidos: '.$e->getMessage());

            return null;
        }
    }
}

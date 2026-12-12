<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\Shared\Services\GoogleDriveClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use RuntimeException;
use Symfony\Component\HttpFoundation\Response;

final class AlmacenamientoEvidenciaDriveService
{
    private const PREFIJO_LOCAL = 'local:';

    public const CARPETA_ANIOS_ANTERIORES = 'Pagos de años anteriores';

    public function __construct(
        private readonly GoogleDriveClient $driveClient,
    ) {}

    public function estaConfiguradoGoogleDrive(): bool
    {
        return $this->driveClient->estaConfigurado();
    }

    /**
     * Sube el archivo temporal de evidencia a SIGI_Evidencias/{Anio}/{CODIGO - Nombre Taller}/ en Google Drive
     * (OAuth 2.0 API v3), vinculando la carpeta por sigi_taller_id para tolerar renombres sin duplicar carpetas
     * y generando un nombre legible ordenado por apellidos. Si en entorno local/testing no hay credenciales,
     * respalda en storage/app/private/evidencias_local/{Anio}/{CodigoTaller}/.
     *
     * @param  array{apellido_paterno?:string, apellido_materno?:?string, nombres?:string}|null  $estudiante
     */
    public function subirDesdeTemporal(
        PagoEstudiante $pago,
        string $tempPath,
        int $anio,
        string $codigoTaller,
        ?int $tallerId = null,
        ?string $nombreTaller = null,
        ?array $estudiante = null,
        ?string $seccion = null,
    ): string {
        $disco = Storage::disk('local');
        if (! $disco->exists($tempPath)) {
            throw new RuntimeException("No existe el archivo temporal de evidencia: {$tempPath}");
        }

        $contenido = $disco->get($tempPath);
        if ($contenido === null) {
            throw new RuntimeException("No se pudo leer el archivo temporal de evidencia: {$tempPath}");
        }

        $extension = strtolower(pathinfo($tempPath, PATHINFO_EXTENSION) ?: 'pdf');
        $nombreArchivo = $this->construirNombreArchivoLegible($pago, $extension, $estudiante);
        $mime = $pago->evidencia_mime ?: 'application/octet-stream';

        // Orden de carpetas: Año / Taller / Grado y sección  (o Año / Pagos de años anteriores)
        $carpetas = $pago->es_pago_anio_anterior
            ? [self::CARPETA_ANIOS_ANTERIORES]
            : [
                $this->nombreCarpetaTaller($codigoTaller, $nombreTaller),
                $this->limpiarNombreDrive((string) $seccion) ?: 'Sin sección',
            ];

        if ($this->estaConfiguradoGoogleDrive()) {
            return $this->subirAGoogleDriveApiV3(
                contenido: $contenido,
                mimeType: $mime,
                nombreArchivo: $nombreArchivo,
                anio: (string) $anio,
                carpetas: $carpetas,
                tallerId: $pago->es_pago_anio_anterior ? null : $tallerId,
                pagoId: (int) $pago->id,
            );
        }

        if (app()->environment(['local', 'testing'])) {
            $carpetaRelativa = $anio.'/'.implode('/', $carpetas);
            $nombreLibre = $this->nombreLibre($nombreArchivo, fn (string $n) => $disco->exists("evidencias_local/{$carpetaRelativa}/{$n}"));
            $rutaRelativa = "{$carpetaRelativa}/{$nombreLibre}";
            $disco->put("evidencias_local/{$rutaRelativa}", $contenido);

            return self::PREFIJO_LOCAL.$rutaRelativa;
        }

        throw new RuntimeException('Las credenciales OAuth 2.0 de Google Drive no están configuradas en el servidor.');
    }

    /**
     * Guarda un archivo en SIGI_Evidencias/{Año}/{carpetas...} de Google Drive (o en el servidor si Drive no está
     * configurado o falla) y devuelve su ubicación: el ID de Drive o "local:{ruta}". Usado por las constancias de devolución.
     *
     * @param  list<string>  $carpetas
     */
    public function guardarArchivo(string $contenido, string $mime, string $nombreArchivo, int $anio, array $carpetas): string
    {
        $carpetas = array_map(fn (string $c) => $this->limpiarNombreDrive($c), $carpetas);
        $nombreArchivo = $this->limpiarNombreDrive($nombreArchivo);

        if ($this->estaConfiguradoGoogleDrive()) {
            try {
                return $this->subirAGoogleDriveApiV3(
                    contenido: $contenido,
                    mimeType: $mime,
                    nombreArchivo: $nombreArchivo,
                    anio: (string) $anio,
                    carpetas: $carpetas,
                    tallerId: null,
                    pagoId: 0,
                );
            } catch (\Throwable $e) {
                Log::warning('Constancia guardada en el servidor (falló Google Drive): '.$e->getMessage());
            }
        }

        $disco = Storage::disk('local');
        $carpetaRelativa = $anio.'/'.implode('/', $carpetas);
        $nombreLibre = $this->nombreLibre($nombreArchivo, fn (string $n) => $disco->exists("evidencias_local/{$carpetaRelativa}/{$n}"));
        $disco->put("evidencias_local/{$carpetaRelativa}/{$nombreLibre}", $contenido);

        return self::PREFIJO_LOCAL."{$carpetaRelativa}/{$nombreLibre}";
    }

    /** Muestra un archivo guardado con guardarArchivo() (servidor) o redirige a Google Drive. */
    public function responderArchivo(string $ubicacion, ?string $nombre, ?string $mime): Response
    {
        if (str_starts_with($ubicacion, self::PREFIJO_LOCAL)) {
            $relativo = 'evidencias_local/'.substr($ubicacion, strlen(self::PREFIJO_LOCAL));
            abort_unless(Storage::disk('local')->exists($relativo), 404, 'El archivo no está disponible.');

            return response(Storage::disk('local')->get($relativo), 200, [
                'Content-Type' => $mime ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="'.addslashes($nombre ?: basename($relativo)).'"',
            ]);
        }

        return redirect()->away("https://drive.google.com/file/d/{$ubicacion}/view");
    }

    /**
     * Nombre de archivo legible, que se ordena por apellido como en la nómina:
     *   AGUIRRE ASTO, ANGEL GABRIEL - Cuota de materiales - S 10.00 - 11-12-2026.jpg
     *   CHAVEZ QUISPE, LUCIA - Cuota de materiales - S 50.00 - 15-04-2026 - Rec 008811.pdf
     *
     * @param  array{apellido_paterno?:string, apellido_materno?:?string, nombres?:string}|null  $estudiante
     */
    public function construirNombreArchivoLegible(
        PagoEstudiante $pago,
        string $extension = 'pdf',
        ?array $estudiante = null,
    ): string {
        $pago->loadMissing(['concepto', 'inscripcion']);

        $estIdFallback = (int) ($pago->es_pago_anio_anterior ? ($pago->estudiante_id ?? 0) : ($pago->inscripcion?->estudiante_id ?? 0));
        $concepto = $pago->es_pago_anio_anterior
            ? (string) ($pago->concepto_libre_nombre ?? 'Pago de año anterior')
            : (string) ($pago->concepto?->nombre ?? 'Concepto');

        $monto = $pago->monto_pagado !== null ? (float) $pago->monto_pagado : (float) $pago->monto;
        $fecha = $pago->voucher_fecha ?? $pago->updated_at ?? $pago->created_at ?? now();

        $partes = [
            $this->nombreEstudiante($estudiante, $estIdFallback),
            Str::limit($this->limpiarNombreDrive($concepto), 60, '') ?: 'Concepto',
            'S '.number_format(max(0.0, $monto), 2, '.', ''),
            $fecha->format('d-m-Y'),
        ];

        $recibo = Str::limit($this->limpiarNombreDrive((string) ($pago->voucher_numero ?? '')), 30, '');
        if ($recibo !== '') {
            $partes[] = 'Rec '.$recibo;
        }

        $extLimpia = preg_replace('/[^a-z0-9]/', '', strtolower($extension)) ?: 'pdf';

        return implode(' - ', $partes).'.'.$extLimpia;
    }

    /**
     * Entrega la vista o redireccion segura de la evidencia de un pago autorizado.
     */
    public function responderEvidencia(PagoEstudiante $pago): Response
    {
        $disco = Storage::disk('local');
        $driveId = $pago->evidencia_drive_id;

        if ($driveId !== null && str_starts_with($driveId, self::PREFIJO_LOCAL)) {
            $relativo = 'evidencias_local/'.substr($driveId, strlen(self::PREFIJO_LOCAL));
            if ($disco->exists($relativo)) {
                return response($disco->get($relativo), 200, [
                    'Content-Type' => $pago->evidencia_mime ?: 'application/octet-stream',
                    'Content-Disposition' => 'inline; filename="'.addslashes($pago->evidencia_nombre ?: basename($relativo)).'"',
                ]);
            }
        }

        if ($driveId !== null && $driveId !== '') {
            return redirect()->away("https://drive.google.com/file/d/{$driveId}/view");
        }

        if ($pago->evidencia_temp_path !== null && $disco->exists($pago->evidencia_temp_path)) {
            return response($disco->get($pago->evidencia_temp_path), 200, [
                'Content-Type' => $pago->evidencia_mime ?: 'application/octet-stream',
                'Content-Disposition' => 'inline; filename="'.addslashes($pago->evidencia_nombre ?: basename($pago->evidencia_temp_path)).'"',
            ]);
        }

        abort(404, 'La evidencia del voucher no está disponible.');
    }

    /**
     * @param  list<string>  $carpetas  subcarpetas dentro del año (la primera es la del taller)
     */
    private function subirAGoogleDriveApiV3(
        string $contenido,
        string $mimeType,
        string $nombreArchivo,
        string $anio,
        array $carpetas,
        ?int $tallerId,
        int $pagoId,
    ): string {
        $token = $this->driveClient->obtenerAccessToken();

        $rootIdConfig = trim((string) config('services.google_drive.root_folder_id', ''));
        $rootNombre = trim((string) config('services.google_drive.root_folder_name', 'SIGI_Evidencias')) ?: 'SIGI_Evidencias';

        $carpetaId = $rootIdConfig !== ''
            ? $rootIdConfig
            : $this->driveClient->asegurarCarpeta($token, $rootNombre, null);

        $carpetaId = $this->driveClient->asegurarCarpeta($token, $anio, $carpetaId);

        foreach ($carpetas as $i => $nombreCarpeta) {
            // La carpeta del taller se reconoce por su ID: si renombran el taller, se renombra la carpeta (sin duplicarla)
            $propiedades = $i === 0 && $tallerId !== null && $tallerId > 0 ? ['sigi_taller_id' => (string) $tallerId] : [];
            $carpetaId = $this->driveClient->asegurarCarpeta(
                token: $token,
                nombreDeseado: $nombreCarpeta,
                parentId: $carpetaId,
                appProperties: $propiedades,
            );
        }

        $propiedadesArchivo = $pagoId > 0 ? ['sigi_pago_id' => (string) $pagoId] : [];
        if ($tallerId !== null && $tallerId > 0) {
            $propiedadesArchivo['sigi_taller_id'] = (string) $tallerId;
        }

        $nombreFinal = $this->nombreLibre(
            $nombreArchivo,
            fn (string $n) => $this->driveClient->existeArchivo($token, $carpetaId, $n),
        );

        return $this->driveClient->subirArchivo(
            token: $token,
            carpetaId: $carpetaId,
            nombreArchivo: $nombreFinal,
            contenido: $contenido,
            mimeType: $mimeType,
            timeoutSegundos: 45,
            appProperties: $propiedadesArchivo,
        );
    }

    private function nombreCarpetaTaller(string $codigoTaller, ?string $nombreTaller): string
    {
        return $this->limpiarNombreDrive((string) $nombreTaller)
            ?: ($this->limpiarNombreDrive($codigoTaller) ?: 'Taller');
    }

    /**
     * Si ya existe un archivo con el mismo nombre en la carpeta, agrega " (2)", " (3)"...
     *
     * @param  callable(string): bool  $existe
     */
    private function nombreLibre(string $nombre, callable $existe): string
    {
        if (! $existe($nombre)) {
            return $nombre;
        }

        $ext = pathinfo($nombre, PATHINFO_EXTENSION);
        $base = $ext !== '' ? substr($nombre, 0, -strlen($ext) - 1) : $nombre;
        for ($n = 2; $n < 100; $n++) {
            $candidato = "{$base} ({$n})".($ext !== '' ? ".{$ext}" : '');
            if (! $existe($candidato)) {
                return $candidato;
            }
        }

        return "{$base} (".Str::lower(Str::random(4)).')'.($ext !== '' ? ".{$ext}" : '');
    }

    /**
     * "APELLIDO_P APELLIDO_M, NOMBRES" (como en la nómina).
     *
     * @param  array{apellido_paterno?:string, apellido_materno?:?string, nombres?:string}|null  $estudiante
     */
    private function nombreEstudiante(?array $estudiante, int $estudianteId): string
    {
        if ($estudiante !== null) {
            $apellidos = $this->limpiarNombreDrive(trim(($estudiante['apellido_paterno'] ?? '').' '.($estudiante['apellido_materno'] ?? '')));
            $nombres = $this->limpiarNombreDrive((string) ($estudiante['nombres'] ?? ''));
            $completo = trim(Str::upper($apellidos).($nombres !== '' ? ', '.Str::upper($nombres) : ''), ' ,');
            if ($completo !== '') {
                return Str::limit($completo, 80, '');
            }
        }

        return $estudianteId > 0 ? "ESTUDIANTE {$estudianteId}" : 'ESTUDIANTE';
    }

    /** Quita los caracteres que Windows/Drive no aceptan en nombres; conserva tildes y ñ. */
    private function limpiarNombreDrive(string $texto): string
    {
        $limpio = preg_replace('#[\\\\/:*?"<>|\x00-\x1F]+#u', ' ', $texto) ?? '';

        return trim((string) preg_replace('/\s+/u', ' ', $limpio), ' .');
    }
}

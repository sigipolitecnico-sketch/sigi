<?php

namespace App\Modules\Shared\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Cliente HTTP de infraestructura transversal para Google Drive API v3 (OAuth 2.0).
 * Sin logica de negocio; reutilizado por modulos que sincronizan archivos con Drive.
 */
final class GoogleDriveClient
{
    public function estaConfigurado(): bool
    {
        $cfg = config('services.google_drive', []);

        return is_array($cfg)
            && trim((string) ($cfg['client_id'] ?? '')) !== ''
            && trim((string) ($cfg['client_secret'] ?? '')) !== ''
            && trim((string) ($cfg['refresh_token'] ?? '')) !== '';
    }

    public function obtenerAccessToken(): string
    {
        $respuesta = Http::asForm()
            ->timeout(20)
            ->post('https://oauth2.googleapis.com/token', [
                'client_id' => (string) config('services.google_drive.client_id'),
                'client_secret' => (string) config('services.google_drive.client_secret'),
                'refresh_token' => (string) config('services.google_drive.refresh_token'),
                'grant_type' => 'refresh_token',
            ]);

        if (! $respuesta->successful()) {
            throw new RuntimeException('No se pudo obtener token OAuth 2.0 de Google Drive: HTTP '.$respuesta->status());
        }

        $token = trim((string) $respuesta->json('access_token', ''));
        if ($token === '') {
            throw new RuntimeException('Respuesta OAuth 2.0 de Google Drive sin access_token.');
        }

        return $token;
    }

    /**
     * Localiza o crea una carpeta en Google Drive.
     * Si se indican $appProperties (ej. ['sigi_taller_id' => '3']), busca primero por esa llave
     * inmutable para no duplicar carpetas cuando se renombra la entidad, y sincroniza el nombre visible.
     *
     * @param  array<string, string>  $appProperties
     */
    public function asegurarCarpeta(
        string $token,
        string $nombreDeseado,
        ?string $parentId,
        array $appProperties = [],
    ): string {
        $escapado = $this->escaparValorQuery($nombreDeseado);
        $parentFiltro = $parentId !== null ? "'{$parentId}' in parents" : "'root' in parents";

        if ($appProperties !== []) {
            $condicionesProp = [];
            foreach ($appProperties as $clave => $valor) {
                $k = $this->escaparValorQuery($clave);
                $v = $this->escaparValorQuery($valor);
                $condicionesProp[] = "appProperties has { key='{$k}' and value='{$v}' }";
            }
            $bloqueProps = implode(' and ', $condicionesProp);
            $criterioIdentidad = "({$bloqueProps} or name='{$escapado}')";
        } else {
            $criterioIdentidad = "name='{$escapado}'";
        }

        $query = "mimeType='application/vnd.google-apps.folder' and trashed=false and {$parentFiltro} and {$criterioIdentidad}";

        $busqueda = Http::withToken($token)
            ->timeout(20)
            ->get('https://www.googleapis.com/drive/v3/files', [
                'q' => $query,
                'fields' => 'files(id,name,appProperties)',
                'pageSize' => 1,
            ]);

        if (! $busqueda->successful()) {
            throw new RuntimeException('No se pudo consultar carpeta en Google Drive: HTTP '.$busqueda->status());
        }

        $existenteId = trim((string) data_get($busqueda->json(), 'files.0.id', ''));
        if ($existenteId !== '') {
            $nombreActual = trim((string) data_get($busqueda->json(), 'files.0.name', ''));
            if ($appProperties !== [] && $nombreActual !== '' && $nombreActual !== $nombreDeseado) {
                $this->actualizarMetadatosCarpeta($token, $existenteId, $nombreDeseado, $appProperties);
            }

            return $existenteId;
        }

        $payload = [
            'name' => $nombreDeseado,
            'mimeType' => 'application/vnd.google-apps.folder',
        ];
        if ($parentId !== null) {
            $payload['parents'] = [$parentId];
        }
        if ($appProperties !== []) {
            $payload['appProperties'] = $appProperties;
        }

        $creacion = Http::withToken($token)
            ->timeout(20)
            ->post('https://www.googleapis.com/drive/v3/files?fields=id', $payload);

        if (! $creacion->successful()) {
            throw new RuntimeException("No se pudo crear la carpeta '{$nombreDeseado}' en Google Drive: HTTP ".$creacion->status());
        }

        $nuevoId = trim((string) $creacion->json('id', ''));
        if ($nuevoId === '') {
            throw new RuntimeException("Google Drive no devolvió ID al crear la carpeta '{$nombreDeseado}'.");
        }

        return $nuevoId;
    }

    /**
     * Sube un archivo binario mediante carga multipart/related y devuelve su ID en Google Drive.
     *
     * @param  array<string, string>  $appProperties
     */
    public function subirArchivo(
        string $token,
        string $carpetaId,
        string $nombreArchivo,
        string $contenido,
        string $mimeType,
        int $timeoutSegundos = 60,
        array $appProperties = [],
    ): string {
        $boundary = 'sigi_drive_'.Str::random(20);
        $meta = [
            'name' => $nombreArchivo,
            'parents' => [$carpetaId],
        ];
        if ($appProperties !== []) {
            $meta['appProperties'] = $appProperties;
        }

        $metadatos = json_encode($meta, JSON_THROW_ON_ERROR);

        $cuerpoMultipart = "--{$boundary}\r\n"
            ."Content-Type: application/json; charset=UTF-8\r\n\r\n"
            ."{$metadatos}\r\n"
            ."--{$boundary}\r\n"
            ."Content-Type: {$mimeType}\r\n\r\n"
            ."{$contenido}\r\n"
            ."--{$boundary}--";

        $respuesta = Http::withToken($token)
            ->timeout($timeoutSegundos)
            ->withBody($cuerpoMultipart, "multipart/related; boundary={$boundary}")
            ->post('https://www.googleapis.com/upload/drive/v3/files?uploadType=multipart&fields=id,name');

        if (! $respuesta->successful()) {
            throw new RuntimeException("Error al subir '{$nombreArchivo}' a Google Drive: HTTP ".$respuesta->status());
        }

        $fileId = trim((string) $respuesta->json('id', ''));
        if ($fileId === '') {
            throw new RuntimeException('Google Drive no devolvió un identificador de archivo válido.');
        }

        return substr($fileId, 0, 128);
    }

    /**
     * Indica si ya hay un archivo (no eliminado) con ese nombre exacto dentro de la carpeta.
     */
    public function existeArchivo(string $token, string $carpetaId, string $nombre): bool
    {
        $respuesta = Http::withToken($token)
            ->timeout(20)
            ->get('https://www.googleapis.com/drive/v3/files', [
                'q' => "name='".$this->escaparValorQuery($nombre)."' and '{$carpetaId}' in parents and trashed=false",
                'fields' => 'files(id)',
                'pageSize' => 1,
            ]);

        if (! $respuesta->successful()) {
            throw new RuntimeException('No se pudo consultar archivos en Google Drive: HTTP '.$respuesta->status());
        }

        return data_get($respuesta->json(), 'files.0.id') !== null;
    }

    /**
     * Mueve un archivo a otra carpeta (sin borrarlo): agrega la carpeta destino y quita las anteriores.
     */
    public function moverArchivo(string $token, string $fileId, string $carpetaDestinoId): void
    {
        $info = Http::withToken($token)
            ->timeout(20)
            ->get("https://www.googleapis.com/drive/v3/files/{$fileId}", ['fields' => 'parents']);

        if (! $info->successful()) {
            throw new RuntimeException('No se pudo consultar el archivo en Google Drive: HTTP '.$info->status());
        }

        $anteriores = implode(',', (array) $info->json('parents', []));

        $respuesta = Http::withToken($token)
            ->timeout(20)
            ->patch('https://www.googleapis.com/drive/v3/files/'.$fileId.'?'.http_build_query([
                'addParents' => $carpetaDestinoId,
                'removeParents' => $anteriores,
                'fields' => 'id,parents',
            ]), []);

        if (! $respuesta->successful()) {
            throw new RuntimeException('No se pudo mover el archivo en Google Drive: HTTP '.$respuesta->status());
        }
    }

    /**
     * @param  array<string, string>  $appProperties
     */
    private function actualizarMetadatosCarpeta(
        string $token,
        string $carpetaId,
        string $nuevoNombre,
        array $appProperties,
    ): void {
        $payload = [
            'name' => $nuevoNombre,
        ];
        if ($appProperties !== []) {
            $payload['appProperties'] = $appProperties;
        }

        Http::withToken($token)
            ->timeout(20)
            ->patch("https://www.googleapis.com/drive/v3/files/{$carpetaId}?fields=id,name", $payload);
    }

    private function escaparValorQuery(string $valor): string
    {
        return str_replace(['\\', "'"], ['\\\\', "\\'"], $valor);
    }
}

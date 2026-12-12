<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ComunicacionesWhatsappService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly ReportesDeudasTalleresService $reportesService,
    ) {}

    /**
     * Registra en comunicaciones_apoderado (soloAgregar) el recordatorio de pago al apoderado
     * y devuelve el enlace directo wa.me/51... listo para abrir en WhatsApp, junto con el PDF
     * de ficha historica cuando se solicita adjuntar el historial del estudiante.
     *
     * @param  array<string, mixed>  $datos
     * @return array{comunicacion: ComunicacionApoderado, whatsapp_url: string, total_envios_anio: int, adjuntar_historial: bool, ficha_pdf_url: ?string}
     */
    public function registrarRecordatorio(array $datos, int $usuarioId): array
    {
        $anioId = (int) ($datos['anio_escolar_id'] ?? 0);
        $estudianteId = (int) ($datos['estudiante_id'] ?? 0);
        $telefonoRaw = trim((string) ($datos['telefono_destino'] ?? ''));
        $asunto = trim((string) ($datos['asunto'] ?? ''));
        $mensaje = trim((string) ($datos['mensaje'] ?? ''));
        $adjuntarHistorial = filter_var($datos['adjuntar_historial'] ?? false, FILTER_VALIDATE_BOOLEAN);

        if ($this->anioEscolarService->obtener($anioId) === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden registrar nuevas comunicaciones en un año escolar cerrado.',
            ]);
        }

        $estudiantes = $this->estudiantesLookup->estudiantes([$estudianteId]);
        if (! isset($estudiantes[$estudianteId])) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante seleccionado no existe.',
            ]);
        }

        $contacto = $this->estudiantesLookup->contactoApoderado($estudianteId);
        $telefonoParaUsar = $telefonoRaw !== '' ? $telefonoRaw : trim((string) ($contacto['telefono'] ?? ''));
        $telefonoWa = $this->normalizarTelefonoWa($telefonoParaUsar);

        if ($telefonoWa === null) {
            throw ValidationException::withMessages([
                'telefono_destino' => 'Indique un número de teléfono móvil válido para WhatsApp (mínimo 9 dígitos).',
            ]);
        }

        if ($asunto === '') {
            throw ValidationException::withMessages([
                'asunto' => 'El asunto del recordatorio es obligatorio.',
            ]);
        }

        if ($mensaje === '') {
            throw ValidationException::withMessages([
                'mensaje' => 'El mensaje del recordatorio no puede estar vacío.',
            ]);
        }

        if ($adjuntarHistorial && ! str_contains($mensaje, 'HISTORIAL DE TALLERES Y PAGOS')) {
            $resumen = $this->reportesService->resumenTextoHistorial($estudianteId);
            $mensaje .= "\n\n".$resumen['texto'];
        }

        $comunicacion = DB::transaction(function () use (
            $estudianteId,
            $anioId,
            $contacto,
            $telefonoWa,
            $asunto,
            $mensaje,
            $adjuntarHistorial,
            $usuarioId
        ) {
            $nueva = ComunicacionApoderado::create([
                'estudiante_id' => $estudianteId,
                'anio_escolar_id' => $anioId,
                'apoderado_id' => $contacto['apoderado_id'] ?? null,
                'telefono_destino' => substr($telefonoWa, 0, 20),
                'canal' => 'whatsapp',
                'asunto' => mb_substr($asunto, 0, 200),
                'mensaje' => $mensaje,
                'usuario_id' => $usuarioId,
                'enviada_en' => now(),
            ]);

            AuditoriaService::registrar(
                'recordatorio_whatsapp',
                $nueva,
                null,
                [
                    'estudiante_id' => $estudianteId,
                    'anio_escolar_id' => $anioId,
                    'telefono_destino' => $nueva->telefono_destino,
                    'asunto' => $nueva->asunto,
                    'adjuntar_historial' => $adjuntarHistorial,
                ],
            );

            return $nueva;
        });

        $totalEnviosAnio = ComunicacionApoderado::query()
            ->where('estudiante_id', $estudianteId)
            ->where('anio_escolar_id', $anioId)
            ->count();

        $textoCompleto = "*{$asunto}*\n\n{$mensaje}";
        $url = 'https://wa.me/'.$telefonoWa.'?text='.rawurlencode($textoCompleto);

        return [
            'comunicacion' => $comunicacion,
            'whatsapp_url' => $url,
            'total_envios_anio' => $totalEnviosAnio,
            'adjuntar_historial' => $adjuntarHistorial,
            'ficha_pdf_url' => $adjuntarHistorial
                ? route('talleres.estudiantes.ficha-deudas', $estudianteId)
                : null,
        ];
    }

    public function normalizarTelefonoWa(string $telefono): ?string
    {
        $soloDigitos = preg_replace('/\D+/', '', $telefono) ?? '';
        if ($soloDigitos === '') {
            return null;
        }

        if (strlen($soloDigitos) === 9) {
            return '51'.$soloDigitos;
        }

        if (strlen($soloDigitos) >= 11 && str_starts_with($soloDigitos, '51')) {
            return substr($soloDigitos, 0, 15);
        }

        if (strlen($soloDigitos) >= 9 && strlen($soloDigitos) <= 15) {
            return '51'.ltrim($soloDigitos, '0');
        }

        return null;
    }
}

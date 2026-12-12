<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Models\DevolucionPago;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Devolución de dinero de un pago (solo Subdirectora). El pago original no se borra:
 *  - Se registra una fila en devoluciones_pago (solo agregar) que aparece en el historial del alumno.
 *  - "Sigue debiendo" = sí: se descuenta lo devuelto de lo pagado y la cuota vuelve a quedar con saldo.
 *  - "Sigue debiendo" = no: la cuota se cierra con lo que quedó pagado (no genera deuda).
 *  En ambos casos lo devuelto deja de contar en el Total recaudado.
 */
final class RegistrarDevolucionPagoService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly AlmacenamientoEvidenciaDriveService $almacenamiento,
    ) {}

    /**
     * @param  array{monto:mixed, fecha:string, motivo:string, sigue_debiendo:mixed}  $datos
     */
    public function registrar(PagoEstudiante $pago, array $datos, int $usuarioId, ?UploadedFile $constancia = null): DevolucionPago
    {
        if (! in_array($pago->estado, ['pagado', 'parcial'], true)) {
            throw ValidationException::withMessages(['pago' => 'Solo se puede devolver dinero de una cuota que tiene pagos registrados.']);
        }

        $pagado = round((float) ($pago->monto_pagado ?? $pago->monto), 2);
        $monto = round((float) $datos['monto'], 2);
        $motivo = trim((string) $datos['motivo']);
        $sigueDebiendo = filter_var($datos['sigue_debiendo'], FILTER_VALIDATE_BOOLEAN);

        if ($monto <= 0 || $monto > $pagado) {
            throw ValidationException::withMessages([
                'monto' => 'El monto a devolver debe ser mayor a S/ 0.00 y no puede superar lo pagado (S/ '.number_format($pagado, 2).').',
            ]);
        }
        if (mb_strlen($motivo) < 3) {
            throw ValidationException::withMessages(['motivo' => 'Escriba el motivo de la devolución.']);
        }

        $anioNumero = (int) ($this->anioDelPago($pago) ?? date('Y'));
        $ubicacion = null;
        if ($constancia !== null) {
            $ubicacion = $this->guardarConstancia($pago, $constancia, $monto, (string) $datos['fecha'], $anioNumero);
        }

        return DB::transaction(function () use ($pago, $pagado, $monto, $motivo, $sigueDebiendo, $datos, $usuarioId, $constancia, $ubicacion) {
            $antes = $pago->only(['estado', 'monto', 'monto_pagado']);
            $quedaPagado = round($pagado - $monto, 2);

            if ($sigueDebiendo) {
                $pago->monto_pagado = $quedaPagado > 0 ? number_format($quedaPagado, 2, '.', '') : null;
                $pago->estado = $quedaPagado > 0
                    ? PagoEstudiante::resolverEstadoPorMonto((float) $pago->monto, $quedaPagado)
                    : 'deuda';
            } else {
                // La cuota se cierra con lo que quedó pagado: no queda saldo pendiente.
                $pago->monto = number_format($quedaPagado, 2, '.', '');
                $pago->monto_pagado = number_format($quedaPagado, 2, '.', '');
                $pago->estado = 'pagado';
            }
            $pago->save();

            $devolucion = DevolucionPago::create([
                'pago_estudiante_id' => (int) $pago->id,
                'monto' => number_format($monto, 2, '.', ''),
                'fecha' => $datos['fecha'],
                'motivo' => $motivo,
                'sigue_debiendo' => $sigueDebiendo,
                'constancia_ubicacion' => $ubicacion,
                'constancia_nombre' => $constancia?->getClientOriginalName(),
                'constancia_mime' => $constancia?->getMimeType(),
                'registrado_por' => $usuarioId > 0 ? $usuarioId : null,
                'creado_en' => now(),
            ]);

            AuditoriaService::registrar(
                'registrar_devolucion_pago',
                $pago,
                $antes,
                $pago->only(['estado', 'monto', 'monto_pagado']) + ['devolucion_id' => $devolucion->id, 'monto_devuelto' => $monto, 'sigue_debiendo' => $sigueDebiendo],
                $motivo,
            );

            return $devolucion;
        });
    }

    private function anioDelPago(PagoEstudiante $pago): ?int
    {
        $pago->loadMissing('inscripcion');
        $anioId = (int) ($pago->inscripcion?->anio_escolar_id ?? $pago->anio_recaudacion_id ?? 0);
        $anio = $anioId > 0 ? $this->anioEscolarService->obtener($anioId) : null;

        return $anio !== null ? (int) $anio['anio'] : null;
    }

    private function guardarConstancia(PagoEstudiante $pago, UploadedFile $archivo, float $monto, string $fecha, int $anio): string
    {
        $estudianteId = (int) ($pago->inscripcion?->estudiante_id ?? $pago->estudiante_id ?? 0);
        $est = $estudianteId > 0 ? ($this->estudiantesLookup->estudiantes([$estudianteId])[$estudianteId] ?? null) : null;
        $alumno = $est !== null
            ? mb_strtoupper(trim(($est['apellido_paterno'] ?? '').' '.($est['apellido_materno'] ?? '')).', '.($est['nombres'] ?? ''))
            : "ESTUDIANTE {$estudianteId}";
        $ext = strtolower($archivo->getClientOriginalExtension() ?: 'pdf');
        $nombre = sprintf('%s - Devolución - S %s - %s.%s', $alumno, number_format($monto, 2, '.', ''), date('d-m-Y', strtotime($fecha)), preg_replace('/[^a-z0-9]/', '', $ext) ?: 'pdf');

        return $this->almacenamiento->guardarArchivo(
            (string) file_get_contents($archivo->getRealPath()),
            $archivo->getMimeType() ?: 'application/octet-stream',
            $nombre,
            $anio,
            ['Devoluciones'],
        );
    }
}

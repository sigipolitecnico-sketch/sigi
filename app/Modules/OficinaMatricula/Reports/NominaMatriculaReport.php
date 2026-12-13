<?php

namespace App\Modules\OficinaMatricula\Reports;

use App\Modules\Shared\Support\PdfTablaRapida;
use Symfony\Component\HttpFoundation\Response;

final class NominaMatriculaReport
{
    private const CONDICION = [
        'nuevo' => 'Nuevo ingresante',
        'ratificacion' => 'Continuador',
        'traslado' => 'Traslado externo',
    ];

    /**
     * Nómina oficial por año, grado y sección (una hoja por sección). Usa el generador rápido
     * (FPDF): con dompdf, 2 900 alumnos tardaban casi un minuto.
     *
     * @param  array<string, mixed>  $nomina
     */
    public function descargar(array $nomina, string $nombreArchivo): Response
    {
        @set_time_limit(300);

        $anio = $nomina['anio']['anio'] ?? '';
        $pdf = new PdfTablaRapida(
            'Nómina Oficial de Matrícula · '.$anio,
            ($nomina['filtro_etiqueta'] ?? 'Todas las secciones').' · Emitido '.now()->format('d/m/Y H:i'),
            'P',
        );

        $pdf->resumen([
            ['etiqueta' => 'Año escolar', 'valor' => $anio.' ('.ucfirst((string) ($nomina['anio']['estado'] ?? '')).')'],
            ['etiqueta' => 'Grado / Sección', 'valor' => (string) ($nomina['alcance_etiqueta'] ?? $nomina['filtro_etiqueta'] ?? 'Todas las secciones'), 'peso' => 1.5],
            ['etiqueta' => 'Situación y condición', 'valor' => (string) ($nomina['situacion_etiqueta'] ?? 'Matriculados activos (en aula)'), 'detalle' => (string) ($nomina['condicion_etiqueta'] ?? 'Todos los ingresos'), 'peso' => 2],
            ['etiqueta' => 'Total estudiantes', 'valor' => (int) ($nomina['total_estudiantes'] ?? 0)],
        ]);

        $columnas = [
            ['titulo' => 'N.º', 'ancho' => 5, 'alinear' => 'R'],
            ['titulo' => 'Documento', 'ancho' => 14, 'mono' => true],
            ['titulo' => 'Código SIAGIE', 'ancho' => 16, 'mono' => true],
            ['titulo' => 'Apellidos y nombres', 'ancho' => 31, 'negrita' => true],
            ['titulo' => 'Condición', 'ancho' => 16],
            ['titulo' => 'Apoderado / Teléfono', 'ancho' => 18],
        ];

        $grupos = array_values($nomina['grupos'] ?? []);
        if ($grupos === []) {
            $pdf->tabla($columnas, [], 'No se encontraron estudiantes matriculados con los filtros seleccionados.');
        }

        foreach ($grupos as $g => $grupo) {
            if ($g > 0) {
                $pdf->nuevaHoja();
            }
            $pdf->tituloBloque(
                ($grupo['grado'] ?? '').' — Sección «'.($grupo['letra'] ?? '').'»',
                'Registros en sección: '.count($grupo['estudiantes'] ?? []),
            );

            $filas = (function () use ($grupo) {
                foreach ($grupo['estudiantes'] ?? [] as $est) {
                    $estado = $est['estado_matricula'] ?? 'matriculado';
                    $nombre = (string) ($est['nombre_completo'] ?? '');
                    if ($estado === 'anulada') {
                        $nombre .= "\nAnulada".(! empty($est['motivo_anulacion']) ? ': '.$est['motivo_anulacion'] : '');
                    } elseif ($estado !== 'matriculado') {
                        $nombre .= "\n".ucfirst((string) $estado);
                    }
                    $tipo = (string) ($est['tipo_matricula'] ?? '');
                    $apoderado = ! empty($est['apoderado_nombre'])
                        ? $est['apoderado_nombre'].(! empty($est['apoderado_telefono']) ? "\nTel. ".$est['apoderado_telefono'] : '')
                        : null;

                    yield [
                        'celdas' => [
                            (string) ($est['nro_orden'] ?? ''),
                            ! empty($est['numero_documento']) ? strtoupper((string) ($est['tipo_documento'] ?? '')).' '.$est['numero_documento'] : 'Pendiente',
                            $est['codigo_siagie'] ?? null,
                            $nombre,
                            self::CONDICION[$tipo] ?? ucfirst($tipo),
                            $apoderado,
                        ],
                        'fondo' => $estado === 'matriculado' ? null : ($estado === 'anulada' ? [253, 236, 236] : [253, 246, 231]),
                    ];
                }
            })();

            $pdf->tabla($columnas, $filas, 'Sin estudiantes en esta sección.');
        }

        return $pdf->descargar($nombreArchivo);
    }
}

<?php

namespace App\Modules\OficinaMatricula\Reports;

use App\Modules\Shared\Support\PdfTablaRapida;
use Symfony\Component\HttpFoundation\Response;

final class DerivacionesReport
{
    /**
     * Libro y cargo oficial de derivación de documentos. Usa el generador rápido (FPDF): con
     * dompdf, 3 000 documentos superaban 4 GB de memoria y no se generaban.
     *
     * @param  array<string, mixed>  $reporte
     */
    public function descargar(array $reporte, string $nombreArchivo): Response
    {
        @set_time_limit(300);

        $anio = $reporte['anio']['anio'] ?? '';
        $pdf = new PdfTablaRapida(
            'Nómina y Cargo de Derivación de Documentos · '.$anio,
            ($reporte['filtro_etiqueta'] ?? 'Todos los vigentes').' · Emitido '.now()->format('d/m/Y H:i'),
        );

        $rango = (string) ($reporte['rango_fechas_etiqueta'] ?? 'Todo el año escolar');
        if (! empty($reporte['buscar'])) {
            $rango .= ' · «'.$reporte['buscar'].'»';
        }
        $pdf->resumen([
            ['etiqueta' => 'Libro anual', 'valor' => $anio.' ('.ucfirst((string) ($reporte['anio']['estado'] ?? '')).')'],
            ['etiqueta' => 'Estado filtrado', 'valor' => (string) ($reporte['estado_etiqueta'] ?? 'Todos los vigentes'), 'peso' => 1.5],
            ['etiqueta' => 'Rango de ingreso / búsqueda', 'valor' => $rango, 'peso' => 2],
            ['etiqueta' => 'Total documentos', 'valor' => (int) ($reporte['total_registros'] ?? 0)],
        ]);

        $filas = (function () use ($reporte) {
            foreach ($reporte['items'] ?? [] as $d) {
                $anulada = ! empty($d['anulada']);

                $asunto = (string) ($d['asunto'] ?? '');
                if (! empty($d['observacion'])) {
                    $asunto .= "\nObs.: ".$d['observacion'];
                }
                if ($anulada && ! empty($d['motivo_anulacion'])) {
                    $asunto .= "\nAnulado: ".$d['motivo_anulacion'];
                }

                $destino = match (true) {
                    $anulada => 'Anulado',
                    ! empty($d['destino']) && ! empty($d['fecha_derivacion']) => $d['destino']."\nDerivado: ".$d['fecha_derivacion'],
                    ! empty($d['destino']) => $d['destino']."\nSin fecha de derivación",
                    default => 'Pendiente de derivar',
                };

                yield [
                    'celdas' => [
                        (string) ($d['correlativo'] ?? ''),
                        $d['fecha_ingreso'] ?? null,
                        trim(($d['documento'] ?? '')."\n".($d['tipo_documento'] ?? '')),
                        trim(($d['interesado_nombre'] ?? '')."\n".($d['interesado_detalle'] ?? '')),
                        $asunto,
                        $destino,
                        $anulada ? 'Sin efecto (registro anulado)' : "\n\n\nFirma / Sello · Fecha: ____/____/______",
                    ],
                    'fondo' => $anulada ? [253, 236, 236] : null,
                    'alto_minimo' => 14,
                ];
            }
        })();

        $pdf->tabla([
            ['titulo' => 'N.º', 'ancho' => 6, 'mono' => true],
            ['titulo' => 'F. ingreso', 'ancho' => 9],
            ['titulo' => 'Documento / Tipo', 'ancho' => 16],
            ['titulo' => 'Interesado / Remitente', 'ancho' => 18],
            ['titulo' => 'Asunto / Observación', 'ancho' => 20],
            ['titulo' => 'Destino / Derivación', 'ancho' => 13],
            ['titulo' => 'Recepción / Firma y sello (cargo)', 'ancho' => 18],
        ], $filas, 'No se encontraron documentos registrados con los filtros seleccionados.');

        return $pdf->descargar($nombreArchivo);
    }
}

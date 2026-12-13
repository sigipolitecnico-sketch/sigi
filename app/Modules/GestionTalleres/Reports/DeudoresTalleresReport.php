<?php

namespace App\Modules\GestionTalleres\Reports;

use App\Modules\Shared\Support\PdfTablaRapida;
use Symfony\Component\HttpFoundation\Response;

final class DeudoresTalleresReport
{
    /**
     * Lista global de deudores en PDF. Usa el generador rápido (FPDF): con dompdf, 650 deudores
     * tardaban más de 30 s y 2 000 más de un minuto y medio.
     *
     * @param  array<string, mixed>  $reporte
     */
    public function descargar(array $reporte, string $nombreArchivo): Response
    {
        @set_time_limit(300);

        $anio = $reporte['anio']['anio'] ?? '';
        $pdf = new PdfTablaRapida(
            'Relación Oficial de Deudores de Talleres Técnicos',
            'Año Escolar '.$anio.' · '.($reporte['filtro_etiqueta'] ?? 'General').' · Emitido '.now()->format('d/m/Y H:i'),
        );

        $pdf->resumen([
            ['etiqueta' => 'Año escolar', 'valor' => $anio.' ('.ucfirst((string) ($reporte['anio']['estado'] ?? '')).')'],
            ['etiqueta' => 'Criterio aplicado', 'valor' => (string) ($reporte['filtro_etiqueta'] ?? 'General'), 'peso' => 1.4],
            ['etiqueta' => 'Estudiantes con deuda', 'valor' => (int) ($reporte['totales']['deudores'] ?? 0)],
            ['etiqueta' => 'Monto total pendiente', 'valor' => 'S/ '.number_format((float) ($reporte['totales']['monto_pendiente'] ?? 0), 2), 'color' => [155, 34, 38]],
        ]);

        $filas = (function () use ($reporte) {
            foreach (array_values($reporte['deudores'] ?? []) as $i => $d) {
                $identificacion = ! empty($d['numero_documento'])
                    ? strtoupper((string) $d['tipo_documento']).' '.$d['numero_documento']
                    : 'Sin doc.';
                if (! empty($d['codigo_siagie'])) {
                    $identificacion .= "\nSIAGIE: ".$d['codigo_siagie'];
                }

                $conceptos = [];
                foreach ($d['conceptos_adeudados'] ?? [] as $ca) {
                    $conceptos[] = ($ca['estado'] ?? 'deuda') === 'parcial'
                        ? sprintf('%s (Parcial · abonó S/ %s · falta S/ %s)', $ca['nombre'], number_format((float) ($ca['monto_pagado'] ?? 0), 2), number_format((float) ($ca['saldo_pendiente'] ?? 0), 2))
                        : sprintf('%s (S/ %s)', $ca['nombre'], number_format((float) ($ca['saldo_pendiente'] ?? $ca['monto'] ?? 0), 2));
                }

                yield ['celdas' => [
                    (string) ($i + 1),
                    trim(($d['taller_codigo'] ?? '')."\n".($d['taller_nombre'] ?? '')),
                    trim(($d['grado'] ?? '').' '.($d['seccion'] ?? '')),
                    $identificacion,
                    $d['nombre_completo'] ?? null,
                    $conceptos !== [] ? implode("\n", $conceptos) : ($d['conceptos_resumen'] ?? null),
                    'S/ '.number_format((float) ($d['monto_pendiente'] ?? 0), 2),
                    $d['apoderado_telefono'] ?? null,
                ]];
            }
        })();

        $pdf->tabla([
            ['titulo' => '#', 'ancho' => 4, 'alinear' => 'R'],
            ['titulo' => 'Taller técnico', 'ancho' => 15],
            ['titulo' => 'Grado/Sec.', 'ancho' => 7],
            ['titulo' => 'Identificación', 'ancho' => 13, 'mono' => true],
            ['titulo' => 'Estudiante', 'ancho' => 22, 'negrita' => true],
            ['titulo' => 'Conceptos adeudados', 'ancho' => 22],
            ['titulo' => 'Pendiente', 'ancho' => 8, 'alinear' => 'R'],
            ['titulo' => 'Apoderado / Tel.', 'ancho' => 9, 'mono' => true],
        ], $filas, 'No se registran estudiantes con deudas pendientes para los filtros seleccionados.');

        return $pdf->descargar($nombreArchivo);
    }
}

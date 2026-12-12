<?php

namespace App\Modules\OficinaMatricula\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

final class DerivacionesReport
{
    /**
     * Genera la respuesta de descarga PDF del reporte/cargo oficial de derivacion de documentos.
     *
     * @param  array<string, mixed>  $reporte
     */
    public function descargar(array $reporte, string $nombreArchivo): Response
    {
        $pdf = Pdf::loadView('oficina_matricula::pdf.derivaciones', [
            'reporte' => $reporte,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($nombreArchivo);
    }
}

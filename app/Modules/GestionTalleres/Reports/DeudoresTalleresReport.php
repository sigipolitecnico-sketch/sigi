<?php

namespace App\Modules\GestionTalleres\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

final class DeudoresTalleresReport
{
    /**
     * @param  array<string, mixed>  $reporte
     */
    public function descargar(array $reporte, string $nombreArchivo): Response
    {
        $pdf = Pdf::loadView('gestion_talleres::pdf.deudores', [
            'reporte' => $reporte,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($nombreArchivo);
    }
}

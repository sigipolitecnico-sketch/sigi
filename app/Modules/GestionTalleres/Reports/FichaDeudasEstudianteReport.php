<?php

namespace App\Modules\GestionTalleres\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

final class FichaDeudasEstudianteReport
{
    /**
     * @param  array<string, mixed>  $ficha
     */
    public function descargar(array $ficha, string $nombreArchivo): Response
    {
        $pdf = Pdf::loadView('gestion_talleres::pdf.ficha_deudas', [
            'ficha' => $ficha,
        ])->setPaper('a4', 'portrait');

        return $pdf->download($nombreArchivo);
    }
}

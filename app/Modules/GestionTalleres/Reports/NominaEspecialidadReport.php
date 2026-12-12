<?php

namespace App\Modules\GestionTalleres\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

final class NominaEspecialidadReport
{
    /**
     * @param  array<string, mixed>  $nomina
     */
    public function descargar(array $nomina, string $nombreArchivo): Response
    {
        $pdf = Pdf::loadView('gestion_talleres::pdf.nomina_especialidad', [
            'nomina' => $nomina,
        ])->setPaper('a4', 'landscape');

        return $pdf->download($nombreArchivo);
    }
}

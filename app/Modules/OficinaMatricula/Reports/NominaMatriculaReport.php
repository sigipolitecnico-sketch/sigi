<?php

namespace App\Modules\OficinaMatricula\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Symfony\Component\HttpFoundation\Response;

final class NominaMatriculaReport
{
    /**
     * Genera la respuesta de descarga PDF de la nomina oficial por anio, grado y seccion.
     *
     * @param  array<string, mixed>  $nomina
     */
    public function descargar(array $nomina, string $nombreArchivo): Response
    {
        $pdf = Pdf::loadView('oficina_matricula::pdf.nomina', [
            'nomina' => $nomina,
        ])->setPaper('a4', 'portrait');

        return $pdf->download($nombreArchivo);
    }
}

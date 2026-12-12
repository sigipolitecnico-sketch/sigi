<?php

namespace App\Modules\OficinaMatricula\Reports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

final class FichaPadronEstudianteReport
{
    /**
     * Descarga la Ficha de Padron individual de un estudiante en PDF.
     *
     * @param  array<string, mixed>  $ficha
     */
    public function descargarIndividual(array $ficha): Response
    {
        $nombreArchivo = $this->construirNombreArchivoIndividual($ficha);

        $pdf = Pdf::loadView('oficina_matricula::pdf.ficha_padron', [
            'ficha' => $ficha,
            'emitidoEn' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait');

        return $pdf->download($nombreArchivo);
    }

    /**
     * @param  array<string, mixed>  $ficha
     */
    private function construirNombreArchivoIndividual(array $ficha): string
    {
        $id = (int) ($ficha['id'] ?? 0);
        $numDoc = trim((string) ($ficha['numero_documento'] ?? ''));
        $identificador = $numDoc !== '' ? Str::slug($numDoc, '_') : "id_{$id}";
        $nombreSlug = Str::slug((string) ($ficha['nombre_completo'] ?? "estudiante_{$id}"), '_');
        if ($nombreSlug === '') {
            $nombreSlug = "estudiante_{$id}";
        }

        return "ficha_padron_{$identificador}_{$nombreSlug}.pdf";
    }
}

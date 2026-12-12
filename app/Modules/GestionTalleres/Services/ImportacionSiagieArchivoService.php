<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\GestionTalleres\Contracts\ImportacionSiagieService;
use App\Modules\GestionTalleres\Imports\EstudiantesTalleresExcelImport;
use Illuminate\Http\UploadedFile;
use Maatwebsite\Excel\Facades\Excel;

/** Adaptador de la importación de Talleres para archivos en disco (carga inicial desde consola). */
final class ImportacionSiagieArchivoService implements ImportacionSiagieService
{
    public function __construct(
        private readonly ImportarEstudiantesTalleresService $importador,
    ) {}

    public function leerCabecera(string $rutaArchivo): array
    {
        $lector = new EstudiantesTalleresExcelImport;
        Excel::import($lector, $rutaArchivo);

        $limpiar = fn (?string $v) => ($v = trim((string) $v)) === '' ? null : mb_strtoupper($v);

        return [
            'grado' => $limpiar($lector->gradoDetectado()),
            'seccion' => $limpiar($lector->seccionDetectada()),
            'filas' => count($lector->filas()),
        ];
    }

    public function previsualizar(string $rutaArchivo, int $anioEscolarId): array
    {
        $archivo = new UploadedFile($rutaArchivo, basename($rutaArchivo), null, null, true);
        $vista = $this->importador->previsualizar($archivo, $anioEscolarId);

        $observaciones = [];
        foreach ($vista['filas'] as $fila) {
            if (! $fila['valido']) {
                $observaciones[] = "fila {$fila['fila']}: ".implode(' ', $fila['errores']);
            }
        }

        return [
            'lote_id' => (string) $vista['lote_id'],
            'total_filas' => (int) $vista['total_filas'],
            'validas' => (int) $vista['validas'],
            'con_errores' => (int) $vista['con_errores'],
            'observaciones' => $observaciones,
        ];
    }

    public function confirmar(string $loteId, int $usuarioId): array
    {
        $r = $this->importador->confirmar($loteId, $usuarioId, omitirErrores: true);

        return [
            'matriculados_oficina' => (int) $r['matriculados_oficina'],
            'asignados_taller' => (int) $r['asignados_taller'],
            'cambios_taller' => (int) $r['cambios_taller'],
            'salidas_registradas' => (int) $r['salidas_registradas'],
            'omitidos' => (int) $r['omitidos'],
        ];
    }
}

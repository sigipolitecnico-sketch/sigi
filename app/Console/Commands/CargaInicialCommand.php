<?php

namespace App\Console\Commands;

use App\Modules\Administracion\Contracts\PreparacionAnioEscolarService;
use App\Modules\GestionTalleres\Contracts\ImportacionSiagieService;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Carga inicial del colegio desde los reportes SIAGIE «Estudiantes por grado, sección y especialidad
 * ocupacional» (un .xlsx por sección). Comando delgado: solo llama a contratos de los módulos.
 * Es idempotente: repetirlo con los mismos archivos no duplica alumnos ni matrículas.
 */
final class CargaInicialCommand extends Command
{
    protected $signature = 'sigi:carga-inicial
        {carpeta : Carpeta con los .xlsx del SIAGIE (uno por sección)}
        {--anio=2026 : Año escolar a crear como activo}
        {--secciones=A,B,C,D,E,F,G : Letras de sección de cada grado}';

    protected $description = 'Crea el año escolar y matricula a los alumnos desde los reportes SIAGIE por sección';

    public function handle(PreparacionAnioEscolarService $preparacion, ImportacionSiagieService $importacion): int
    {
        $carpeta = rtrim((string) $this->argument('carpeta'), '/\\');
        $archivos = is_dir($carpeta) ? (glob($carpeta.DIRECTORY_SEPARATOR.'*.xlsx') ?: []) : [];
        sort($archivos, SORT_NATURAL);
        if ($archivos === []) {
            $this->error(is_dir($carpeta) ? "La carpeta {$carpeta} no tiene archivos .xlsx." : "No existe la carpeta {$carpeta}.");

            return self::FAILURE;
        }

        try {
            $anio = $preparacion->preparar((int) $this->option('anio'), explode(',', (string) $this->option('secciones')));
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }
        $this->info("Año escolar {$anio['anio']} activo con {$anio['secciones_por_grado']} secciones por grado.");

        $vistas = [];
        $totales = ['alumnos' => 0, 'matriculados' => 0, 'con_taller' => 0, 'trasladados' => 0, 'omitidos' => 0];
        $avisos = [];

        foreach ($archivos as $ruta) {
            $nombre = basename($ruta);
            try {
                $cabecera = $importacion->leerCabecera($ruta);
                $clave = trim($cabecera['grado'].' '.$cabecera['seccion']);
                if ($cabecera['filas'] === 0) {
                    $avisos[] = "{$nombre}: no tiene alumnos (archivo vacío).";

                    continue;
                }
                if (isset($vistas[$clave])) {
                    $avisos[] = "{$nombre}: es la misma sección ({$clave}) que {$vistas[$clave]}; se omitió por estar repetido.";

                    continue;
                }
                $vistas[$clave] = $nombre;

                $vista = $importacion->previsualizar($ruta, $anio['id']);
                foreach ($vista['observaciones'] as $obs) {
                    $avisos[] = "{$nombre} {$obs}";
                }
                $resultado = $vista['validas'] > 0
                    ? $importacion->confirmar($vista['lote_id'], 0)
                    : ['matriculados_oficina' => 0, 'asignados_taller' => 0, 'salidas_registradas' => 0, 'omitidos' => $vista['total_filas']];
            } catch (ValidationException $e) {
                $avisos[] = "{$nombre}: ".collect($e->errors())->flatten()->implode(' ');

                continue;
            } catch (Throwable $e) {
                $avisos[] = "{$nombre}: error inesperado ({$e->getMessage()}).";

                continue;
            }

            $totales['alumnos'] += $vista['total_filas'];
            $totales['matriculados'] += $resultado['matriculados_oficina'];
            $totales['con_taller'] += $resultado['asignados_taller'];
            $totales['trasladados'] += $resultado['salidas_registradas'];
            $totales['omitidos'] += $resultado['omitidos'];
            $this->line(sprintf('  %-12s %3d alumnos  ← %s', $clave, $vista['total_filas'], $nombre));
        }

        $this->newLine();
        $this->table(['Alumnos leídos', 'Matrículas nuevas', 'Asignados a taller', 'Trasladados/retirados', 'Omitidos'], [array_values($totales)]);

        if ($avisos !== []) {
            $this->warn('Observaciones:');
            foreach ($avisos as $aviso) {
                $this->line("  - {$aviso}");
            }
        }

        return self::SUCCESS;
    }
}

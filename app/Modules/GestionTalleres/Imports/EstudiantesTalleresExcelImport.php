<?php

namespace App\Modules\GestionTalleres\Imports;

use App\Modules\Shared\Support\FiltroRangoExcel;
use App\Modules\Shared\Support\LectorHojaExcel;
use Illuminate\Support\Str;
use Maatwebsite\Excel\Concerns\Import;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithReadFilter;
use Maatwebsite\Excel\Events\BeforeSheet;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/**
 * Lector compatible con el reporte oficial SIAGIE "Estudiantes por grado, sección y especialidad ocupacional"
 * (doble fila de cabecera + metadatos institucionales GRADO / SECCIÓN) y con la plantilla propia de SIGI.
 */
final class EstudiantesTalleresExcelImport implements Import, WithEvents, WithMultipleSheets, WithReadFilter
{
    private const MAX_FILAS = 5000;

    private const MAX_COLUMNAS = 52;

    private const CABECERAS_CLAVE = [
        'apellido_paterno',
        'paterno',
        'primer_apellido',
        'nombres',
        'nombre',
        'codigo_siagie',
        'codigo_del_estudiante',
        'cod_estudiante',
        'especialidad_ocupacional',
        'especialidad_ocupacional_taller',
        'taller',
    ];

    /**
     * @var list<array{fila: int, valores: array<string, mixed>}>
     */
    private array $filas = [];

    private ?string $gradoDetectado = null;

    private ?string $seccionDetectada = null;

    private bool $procesado = false;

    /**
     * @return array<int, self>
     */
    public function sheets(): array
    {
        return [0 => $this];
    }

    public function readFilter(): IReadFilter
    {
        return new FiltroRangoExcel(self::MAX_FILAS, self::MAX_COLUMNAS);
    }

    /**
     * @return array<class-string, callable>
     */
    public function registerEvents(): array
    {
        return [
            BeforeSheet::class => function (BeforeSheet $event): void {
                if ($this->procesado) {
                    return;
                }
                $this->procesado = true;
                $this->procesarHoja($event->sheet->getDelegate());
            },
        ];
    }

    private function procesarHoja(Worksheet $hoja): void
    {
        $filasRaw = LectorHojaExcel::extraerFilasConIndice($hoja, self::MAX_COLUMNAS, self::MAX_FILAS);
        if ($filasRaw === []) {
            return;
        }

        $indiceCabecera = null;
        $cabeceras = [];
        $primerIndice = array_key_first($filasRaw);

        foreach ($filasRaw as $idx => $celdasFila) {
            if ($idx >= 25) {
                break;
            }
            $normalizadas = array_map(fn ($v) => $this->normalizarCabecera($v), $celdasFila);
            $coincidencias = array_intersect($normalizadas, self::CABECERAS_CLAVE);

            if (count($coincidencias) >= 2) {
                $indiceCabecera = $idx;
                $cabeceras = $normalizadas;
                break;
            }
        }

        if ($cabeceras === [] || $indiceCabecera === null) {
            $indiceCabecera = $primerIndice ?? 0;
            $cabeceras = array_map(fn ($v) => $this->normalizarCabecera($v), $filasRaw[$indiceCabecera] ?? []);
        }

        // Doble fila de cabecera del SIAGIE: completar celdas vacias con la fila inmediatamente superior
        if ($indiceCabecera > 0) {
            $celdasSuperior = $filasRaw[$indiceCabecera - 1] ?? [];
            $totalColumnas = max(count($cabeceras), count($celdasSuperior));

            for ($pos = 0; $pos < $totalColumnas; $pos++) {
                $actual = $cabeceras[$pos] ?? '';
                if ($actual === '') {
                    $cabeceras[$pos] = $this->normalizarCabecera($celdasSuperior[$pos] ?? null);
                } else {
                    $cabeceras[$pos] = $actual;
                }
            }

            // Autodetectar GRADO y SECCION en el bloque institucional superior
            for ($r = 0; $r + 1 < $indiceCabecera; $r++) {
                $filaEtiquetas = $filasRaw[$r] ?? [];
                $filaValores = $filasRaw[$r + 1] ?? [];
                if ($filaEtiquetas === [] || $filaValores === []) {
                    continue;
                }

                foreach ($filaEtiquetas as $col => $etiquetaRaw) {
                    $etiqueta = $this->normalizarCabecera($etiquetaRaw);

                    if (in_array($etiqueta, ['grado', 'grado_de_estudio'], true) && $this->gradoDetectado === null) {
                        $val = isset($filaValores[$col]) ? trim((string) $filaValores[$col]) : '';
                        if ($val !== '') {
                            $this->gradoDetectado = $val;
                        }
                    }

                    if ($etiqueta === 'seccion' && $this->seccionDetectada === null) {
                        $val = isset($filaValores[$col]) ? trim((string) $filaValores[$col]) : '';
                        if ($val !== '') {
                            $this->seccionDetectada = $val;
                        }
                    }
                }
            }
        }

        foreach ($filasRaw as $idx => $celdas) {
            if ($idx <= $indiceCabecera) {
                continue;
            }

            $asociativo = [];
            $tieneDatos = false;

            foreach ($cabeceras as $pos => $clave) {
                if ($clave === '') {
                    continue;
                }
                $valor = $celdas[$pos] ?? null;
                if ($valor !== null && trim((string) $valor) !== '') {
                    $tieneDatos = true;
                }
                $asociativo[$clave] = $valor;
            }

            if (! $tieneDatos) {
                continue;
            }

            $this->filas[] = [
                'fila' => $idx + 1,
                'valores' => $asociativo,
            ];
        }
    }

    /**
     * @return list<array{fila: int, valores: array<string, mixed>}>
     */
    public function filas(): array
    {
        return $this->filas;
    }

    public function gradoDetectado(): ?string
    {
        return $this->gradoDetectado;
    }

    public function seccionDetectada(): ?string
    {
        return $this->seccionDetectada;
    }

    private function normalizarCabecera(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        return Str::slug(trim((string) $valor), '_');
    }
}

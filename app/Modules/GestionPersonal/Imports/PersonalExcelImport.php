<?php

namespace App\Modules\GestionPersonal\Imports;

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

final class PersonalExcelImport implements Import, WithEvents, WithMultipleSheets, WithReadFilter
{
    private const MAX_FILAS = 5000;

    private const MAX_COLUMNAS = 52;

    /**
     * @var list<array{fila: int, valores: array<string, mixed>}>
     */
    private array $filas = [];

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

        $indiceCabecera = array_key_first($filasRaw) ?? 0;
        $cabeceras = [];
        foreach ($filasRaw[$indiceCabecera] ?? [] as $pos => $valor) {
            $clave = $valor !== null ? Str::slug(trim((string) $valor), '_') : '';
            if ($clave !== '') {
                $cabeceras[$pos] = $clave;
            }
        }

        foreach ($filasRaw as $idx => $celdas) {
            if ($idx <= $indiceCabecera) {
                continue;
            }

            $arreglo = [];
            $tieneContenido = false;
            foreach ($cabeceras as $pos => $clave) {
                $valor = $celdas[$pos] ?? null;
                if ($valor !== null && trim((string) $valor) !== '') {
                    $tieneContenido = true;
                }
                $arreglo[$clave] = $valor;
            }

            if (! $tieneContenido) {
                continue;
            }

            $this->filas[] = [
                'fila' => $idx + 1,
                'valores' => $arreglo,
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
}

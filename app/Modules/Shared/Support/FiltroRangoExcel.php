<?php

namespace App\Modules\Shared\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;

/**
 * Filtro técnico para lectores PhpSpreadsheet que descarta en flujo XML/CSV
 * cualquier celda fuera del rango máximo de filas y columnas esperadas,
 * evitando que formatos fantasma hasta XFD o la fila 1 048 576 agoten la RAM.
 */
final class FiltroRangoExcel implements IReadFilter
{
    public function __construct(
        private readonly int $maxFilas = 10000,
        private readonly int $maxColumnas = 52,
    ) {}

    public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
    {
        if ($row < 1 || $row > $this->maxFilas) {
            return false;
        }

        $largo = strlen($columnAddress);
        if ($largo === 1) {
            return $this->maxColumnas >= 26 || (ord(strtoupper($columnAddress)) - 64) <= $this->maxColumnas;
        }

        if ($largo === 2 && $this->maxColumnas === 52) {
            $primera = strtoupper($columnAddress[0]);

            return $primera === 'A';
        }

        if ($largo > 2) {
            return false;
        }

        return Coordinate::columnIndexFromString($columnAddress) <= $this->maxColumnas;
    }
}

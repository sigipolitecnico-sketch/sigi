<?php

namespace App\Modules\Shared\Support;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use Throwable;

/**
 * Extrae únicamente las filas y celdas con contenido real desde una hoja PhpSpreadsheet
 * usando las coordenadas indexadas en memoria (sin iterar filas/columnas vacías ni
 * invocar el contenedor de Laravel por celda), preservando el índice 0-based original
 * de cada fila para reportes de línea exacta (`fila = $idx + 1`).
 */
final class LectorHojaExcel
{
    /**
     * @return array<int, list<mixed>> Mapa [indiceFila0Based => lista densa de celdas desde columna A]
     */
    public static function extraerFilasConIndice(
        Worksheet $hoja,
        int $maxColumnas = 52,
        int $maxFilas = 10000,
    ): array {
        $coleccion = $hoja->getCellCollection();
        $coordenadas = $coleccion->getSortedCoordinates();

        if ($coordenadas === []) {
            return [];
        }

        /** @var array<int, array<int, mixed>> $porFila */
        $porFila = [];
        /** @var array<int, int> $maxColPorFila */
        $maxColPorFila = [];

        foreach ($coordenadas as $coordenada) {
            $celda = $coleccion->get($coordenada);
            if ($celda === null) {
                continue;
            }

            $valor = $celda->getValue();
            if ($valor instanceof RichText) {
                $valor = $valor->getPlainText();
            } elseif ($celda->isFormula()) {
                try {
                    $valor = $celda->getCalculatedValue();
                } catch (Throwable) {
                    $valor = $celda->getOldCalculatedValue();
                }
            }

            if ($valor === null || (is_string($valor) && trim($valor) === '')) {
                continue;
            }

            [$colUno, $filaUno] = Coordinate::indexesFromString($coordenada);
            if ($filaUno < 1 || $filaUno > $maxFilas || $colUno < 1 || $colUno > $maxColumnas) {
                continue;
            }

            $idxFila = $filaUno - 1;
            $idxCol = $colUno - 1;

            $porFila[$idxFila][$idxCol] = $valor;
            if (! isset($maxColPorFila[$idxFila]) || $idxCol > $maxColPorFila[$idxFila]) {
                $maxColPorFila[$idxFila] = $idxCol;
            }
        }

        $resultado = [];
        foreach ($porFila as $idxFila => $celdas) {
            $base = array_fill(0, $maxColPorFila[$idxFila] + 1, null);
            foreach ($celdas as $idxCol => $valor) {
                $base[$idxCol] = $valor;
            }
            /** @var list<mixed> $densa */
            $densa = array_values($base);
            $resultado[$idxFila] = $densa;
        }

        ksort($resultado);

        return $resultado;
    }
}

<?php

namespace App\Modules\Shared\Support;

use FPDF;
use Symfony\Component\HttpFoundation\Response;

/**
 * Generador rápido de reportes PDF tabulares (FPDF) para listados grandes (deudores, nómina,
 * derivaciones).
 *
 * dompdf arma todo el documento en memoria como HTML: con unos 3 000 alumnos la nómina tardaba
 * casi un minuto y el libro de derivaciones superaba 4 GB de memoria. Este generador escribe fila
 * por fila: miles de filas en pocos segundos y con poca memoria. Mantiene el estilo institucional
 * (encabezado, recuadro de resumen, tabla con encabezado repetido en cada hoja y numeración).
 * Es el mismo generador que usa el sistema Bienes Patrimoniales.
 */
class PdfTablaRapida extends FPDF
{
    private const VINO = [139, 30, 30];

    private const TINTA = [28, 27, 25];

    private const GRIS = [107, 103, 95];

    private const LINEA = [230, 227, 220];

    private const FONDO_ENCABEZADO = [243, 241, 236];

    /** @var list<array{titulo:string, ancho:float, alinear?:string, mono?:bool}> */
    private array $columnas = [];

    private bool $dentroDeTabla = false;

    private string $generadoEn;

    public function __construct(
        private readonly string $tituloReporte,
        private readonly string $subtitulo = '',
        string $orientacion = 'L',
    ) {
        parent::__construct($orientacion, 'mm', 'A4');
        $this->generadoEn = now()->format('d/m/Y H:i');
        $this->SetMargins(12, 12, 12);
        $this->SetAutoPageBreak(true, 14);
        $this->AliasNbPages('{nb}');
        $this->SetTitle($this->t($tituloReporte), false);
        $this->SetCreator('SIGI');
        $this->AddPage();
    }

    /** Convierte UTF-8 al juego de caracteres de las fuentes base del PDF (tildes, ñ, —). */
    public function t(?string $texto): string
    {
        $texto = (string) $texto;
        $convertido = @iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $texto);

        return $convertido === false ? $texto : $convertido;
    }

    public function Header(): void
    {
        $ancho = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $y = $this->GetY();

        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(...self::GRIS);
        $this->Cell($ancho * 0.55, 3.5, $this->t('SIGI · SISTEMA INTEGRADO DE GESTIÓN INSTITUCIONAL'));
        $this->SetFont('Helvetica', 'B', 11);
        $this->SetTextColor(...self::VINO);
        $this->Cell($ancho * 0.45, 3.5, $this->t($this->tituloReporte), 0, 0, 'R');
        $this->Ln(4.5);

        $this->SetFont('Times', '', 11.5);
        $this->SetTextColor(...self::TINTA);
        $this->Cell($ancho * 0.55, 4.5, $this->t('I.E. Politécnico Rafael Santiago Loayza Guevara'));
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(...self::GRIS);
        $this->Cell($ancho * 0.45, 4.5, $this->t($this->subtitulo), 0, 0, 'R');
        $this->Ln(5.5);

        $this->SetDrawColor(...self::VINO);
        $this->SetLineWidth(0.4);
        $this->Line($this->lMargin, $this->GetY(), $this->lMargin + $ancho, $this->GetY());
        $this->SetLineWidth(0.2);
        $this->Ln(3);

        if ($this->dentroDeTabla) {
            $this->encabezadoTabla();
        }
        unset($y);
    }

    public function Footer(): void
    {
        $this->SetY(-10);
        $ancho = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $this->SetDrawColor(...self::LINEA);
        $this->Line($this->lMargin, $this->GetY(), $this->lMargin + $ancho, $this->GetY());
        $this->SetFont('Helvetica', '', 7);
        $this->SetTextColor(...self::GRIS);
        $this->Cell($ancho / 2, 5, $this->t('SIGI · Documento institucional generado el '.$this->generadoEn));
        $this->Cell($ancho / 2, 5, $this->t('Página '.$this->PageNo().' de {nb}'), 0, 0, 'R');
    }

    /**
     * Recuadro de resumen con cifras grandes.
     *
     * @param  list<array{etiqueta:string, valor:string|int, color?:array{0:int,1:int,2:int}, detalle?:string, peso?:float}>  $celdas
     */
    public function resumen(array $celdas): void
    {
        $ancho = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $pesos = array_map(fn ($c) => (float) ($c['peso'] ?? 1), $celdas);
        $totalPesos = array_sum($pesos) ?: 1;
        $x0 = $this->lMargin;
        $y0 = $this->GetY();
        $alto = 13;

        $this->SetFillColor(250, 249, 246);
        $this->SetDrawColor(...self::LINEA);
        $this->Rect($x0, $y0, $ancho, $alto, 'DF');

        $x = $x0 + 3;
        foreach ($celdas as $i => $celda) {
            $anchoCelda = $ancho * $pesos[$i] / $totalPesos;
            $this->SetXY($x, $y0 + 1.8);
            $this->SetFont('Helvetica', '', 6.5);
            $this->SetTextColor(...self::GRIS);
            $this->Cell($anchoCelda - 4, 3, $this->t(mb_strtoupper($celda['etiqueta'])));
            $this->SetXY($x, $y0 + 5);
            $this->SetFont('Helvetica', 'B', 10.5);
            $this->SetTextColor(...($celda['color'] ?? self::TINTA));
            $this->Cell($anchoCelda - 4, 4.5, $this->t($this->ajustar((string) $celda['valor'], $anchoCelda - 4)));
            if (! empty($celda['detalle'])) {
                $this->SetXY($x, $y0 + 9.4);
                $this->SetFont('Helvetica', '', 6.3);
                $this->SetTextColor(...self::GRIS);
                $this->Cell($anchoCelda - 4, 3, $this->t($this->ajustar($celda['detalle'], $anchoCelda - 4)));
            }
            $x += $anchoCelda;
        }
        $this->SetXY($x0, $y0 + $alto + 3);
        $this->SetTextColor(...self::TINTA);
    }

    public function nota(string $texto): void
    {
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(...self::GRIS);
        $this->MultiCell(0, 3.6, $this->t($texto));
        $this->Ln(1.5);
        $this->SetTextColor(...self::TINTA);
    }

    /**
     * Tabla con encabezado repetido en cada hoja; el texto largo pasa a varias líneas (no se corta).
     * Los anchos se escalan para ocupar todo el ancho útil.
     *
     * @param  list<array{titulo:string, ancho:float, alinear?:string, mono?:bool, negrita?:bool}>  $columnas
     * @param  iterable<array{celdas:list<string|null>, color?:array{0:int,1:int,2:int}|null, fondo?:array{0:int,1:int,2:int}|null, alto_minimo?:float}>  $filas
     */
    public function tabla(array $columnas, iterable $filas, string $mensajeVacio = 'Sin registros para los filtros seleccionados.'): void
    {
        $util = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        $suma = array_sum(array_column($columnas, 'ancho')) ?: 1;
        $this->columnas = array_map(fn ($c) => ['ancho' => $c['ancho'] * $util / $suma] + $c, $columnas);

        $this->dentroDeTabla = true;
        $this->encabezadoTabla();

        $hay = false;
        $tamano = 7.4;
        $interlinea = 3.3;
        foreach ($filas as $fila) {
            $hay = true;
            $textos = array_map(fn ($v) => $this->t($v === null || $v === '' ? '—' : (string) $v), $fila['celdas']);

            $lineas = 1;
            foreach ($this->columnas as $i => $col) {
                $this->SetFont(! empty($col['mono']) ? 'Courier' : 'Helvetica', ! empty($col['negrita']) ? 'B' : '', $tamano);
                $lineas = max($lineas, $this->contarLineas($col['ancho'] - 2, $textos[$i] ?? ''));
            }
            $alto = max($lineas * $interlinea + 2, (float) ($fila['alto_minimo'] ?? 0));

            if ($this->GetY() + $alto > $this->PageBreakTrigger) {
                $this->AddPage($this->CurOrientation);
            }

            $x = $this->lMargin;
            $y = $this->GetY();
            if (! empty($fila['fondo'])) {
                $this->SetFillColor(...$fila['fondo']);
                $this->Rect($x, $y, $util, $alto, 'F');
            }
            foreach ($this->columnas as $i => $col) {
                $this->SetXY($x + 1, $y + 1);
                $negrita = ! empty($col['negrita']) || ($i === 0 && ! empty($fila['color']));
                $this->SetFont(! empty($col['mono']) ? 'Courier' : 'Helvetica', $negrita ? 'B' : '', $tamano);
                $this->SetTextColor(...($i === 0 && ! empty($fila['color']) ? $fila['color'] : self::TINTA));
                $this->MultiCell($col['ancho'] - 2, $interlinea, $textos[$i] ?? '', 0, $col['alinear'] ?? 'L');
                $x += $col['ancho'];
            }
            $this->SetDrawColor(...self::LINEA);
            $this->Line($this->lMargin, $y + $alto, $this->lMargin + $util, $y + $alto);
            $this->SetXY($this->lMargin, $y + $alto);
        }

        if (! $hay) {
            $this->SetFont('Helvetica', '', 8);
            $this->SetTextColor(...self::GRIS);
            $this->Cell($util, 10, $this->t($mensajeVacio), 0, 1, 'C');
        }
        $this->dentroDeTabla = false;
        $this->SetTextColor(...self::TINTA);
    }

    /** Título de un bloque (por ejemplo "1.er grado — Sección A") con un dato a la derecha. */
    public function tituloBloque(string $titulo, string $derecha = ''): void
    {
        $ancho = $this->GetPageWidth() - $this->lMargin - $this->rMargin;
        if ($this->GetY() + 16 > $this->PageBreakTrigger) {
            $this->AddPage($this->CurOrientation);
        }
        $this->SetFont('Times', 'B', 12);
        $this->SetTextColor(...self::TINTA);
        $this->Cell($ancho * 0.65, 6, $this->t($titulo));
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(...self::GRIS);
        $this->Cell($ancho * 0.35, 6, $this->t($derecha), 0, 1, 'R');
        $this->Ln(1);
        $this->SetTextColor(...self::TINTA);
    }

    public function nuevaHoja(): void
    {
        $this->AddPage($this->CurOrientation);
    }

    public function descargar(string $nombreArchivo): Response
    {
        return new Response($this->Output('S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$nombreArchivo.'"',
        ]);
    }

    private function encabezadoTabla(): void
    {
        $this->SetFont('Helvetica', 'B', 6.8);
        $this->SetFillColor(...self::FONDO_ENCABEZADO);
        $this->SetTextColor(...self::GRIS);
        $this->SetDrawColor(...self::LINEA);
        foreach ($this->columnas as $col) {
            $this->Cell($col['ancho'], 6, $this->t($this->ajustar(mb_strtoupper($col['titulo']), $col['ancho'] - 1)), 'TB', 0, $col['alinear'] ?? 'L', true);
        }
        $this->Ln();
        $this->SetTextColor(...self::TINTA);
    }

    /** Cuenta las líneas que ocupará un texto en un ancho dado (misma regla de corte que MultiCell). */
    private function contarLineas(float $ancho, string $texto): int
    {
        $cw = $this->CurrentFont['cw'];
        // mismo ancho util que MultiCell (descuenta el margen interno de la celda a cada lado)
        $wmax = ($ancho - 2 * $this->cMargin) * 1000 / $this->FontSize;
        $s = str_replace("\r", '', $texto);
        $nb = strlen($s);
        if ($nb > 0 && $s[$nb - 1] === "\n") {
            $nb--;
        }
        $sep = -1;
        $i = 0;
        $j = 0;
        $l = 0;
        $nl = 1;
        while ($i < $nb) {
            $c = $s[$i];
            if ($c === "\n") {
                $i++;
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;

                continue;
            }
            if ($c === ' ') {
                $sep = $i;
            }
            $l += $cw[$c] ?? 500;
            if ($l > $wmax) {
                if ($sep === -1) {
                    if ($i === $j) {
                        $i++;
                    }
                } else {
                    $i = $sep + 1;
                }
                $sep = -1;
                $j = $i;
                $l = 0;
                $nl++;
            } else {
                $i++;
            }
        }

        return $nl;
    }

    /** Recorta solo textos del recuadro de resumen que no entran (las filas de la tabla nunca se recortan). */
    private function ajustar(string $texto, float $ancho): string
    {
        if ($this->GetStringWidth($this->t($texto)) <= $ancho) {
            return $texto;
        }
        while (mb_strlen($texto) > 3 && $this->GetStringWidth($this->t($texto.'…')) > $ancho) {
            $texto = mb_substr($texto, 0, -1);
        }

        return $texto.'…';
    }
}

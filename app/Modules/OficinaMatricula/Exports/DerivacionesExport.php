<?php

namespace App\Modules\OficinaMatricula\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class DerivacionesExport implements FromArray, WithStyles, WithTitle
{
    /**
     * @param  array<string, mixed>  $reporte
     */
    public function __construct(
        private readonly array $reporte,
    ) {}

    public function title(): string
    {
        $anio = $this->reporte['anio']['anio'] ?? 'SIGI';

        return "Derivaciones_{$anio}";
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $anioNumero = $this->reporte['anio']['anio'] ?? '';
        $filtroEtiqueta = $this->reporte['filtro_etiqueta'] ?? 'Todos los vigentes';
        $total = $this->reporte['total_registros'] ?? 0;

        $filas = [
            ["I.E. Politécnico Rafael Santiago Loayza Guevara — Libro Anual de Derivación de Documentos {$anioNumero}"],
            ["Filtros aplicados: {$filtroEtiqueta} | Total registros: {$total}"],
            [''],
            [
                'N.º Correlativo',
                'Fecha Ingreso',
                'Tipo Documento',
                'Documento',
                'Interesado / Remitente',
                'Detalle Interesado',
                'Asunto',
                'Oficina Destino',
                'Fecha Derivación',
                'Estado',
                'Observación / Motivo Anulación',
                'Recepción / Firma (Cargo)',
            ],
        ];

        foreach ($this->reporte['items'] ?? [] as $d) {
            $anulada = ! empty($d['anulada']);
            $derivado = ! $anulada && ! empty($d['destino']) && ! empty($d['fecha_derivacion']);

            $estadoTexto = $anulada
                ? 'Anulado'
                : ($derivado ? 'Derivado / Despachado' : 'Pendiente de derivar');

            $obsTexto = $anulada
                ? ('Anulado: '.($d['motivo_anulacion'] ?? ''))
                : ($d['observacion'] ?? '');

            $filas[] = [
                $d['correlativo'] ?? $d['numero'],
                $d['fecha_ingreso'] ?? '',
                $d['tipo_documento'] ?? '',
                $d['documento'] ?? '',
                $d['interesado_nombre'] ?? '',
                $d['interesado_detalle'] ?? '',
                $d['asunto'] ?? '',
                $d['destino'] ?? '',
                $d['fecha_derivacion'] ?? '',
                $estadoTexto,
                $obsTexto,
                $anulada ? 'ANULADO' : '',
            ];
        }

        return $filas;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public function styles(Worksheet $sheet): array
    {
        return [
            1 => ['font' => ['bold' => true, 'size' => 12]],
            2 => ['font' => ['italic' => true, 'size' => 10]],
            4 => ['font' => ['bold' => true]],
        ];
    }
}

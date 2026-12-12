<?php

namespace App\Modules\GestionTalleres\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;

final class DeudoresTalleresExport implements FromArray, WithHeadings, WithTitle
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

        return "Deudores_Talleres_{$anio}";
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Año Escolar',
            'Código Taller',
            'Taller Técnico',
            'Grado',
            'Sección',
            'Tipo Doc.',
            'N.º Documento',
            'Código SIAGIE',
            'Estudiante',
            'Conceptos Adeudados',
            'Monto Pendiente (S/)',
            'Apoderado',
            'Teléfono Apoderado',
            'Recordatorios Enviados',
        ];
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $anioNumero = $this->reporte['anio']['anio'] ?? '';
        $filas = [];

        foreach ($this->reporte['deudores'] ?? [] as $d) {
            $filas[] = [
                $anioNumero,
                $d['taller_codigo'],
                $d['taller_nombre'],
                $d['grado'],
                $d['seccion'],
                $d['tipo_documento'] ? mb_strtoupper((string) $d['tipo_documento']) : '',
                $d['numero_documento'] ?? '',
                $d['codigo_siagie'] ?? '',
                $d['nombre_completo'],
                $d['conceptos_resumen'],
                number_format((float) $d['monto_pendiente'], 2, '.', ''),
                $d['apoderado_nombre'] ?? '',
                $d['apoderado_telefono'] ?? '',
                $d['comunicaciones_count'] ?? 0,
            ];
        }

        return $filas;
    }
}

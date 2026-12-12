<?php

namespace App\Modules\OficinaMatricula\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class NominaMatriculaExport implements FromArray, WithStyles, WithTitle
{
    /**
     * @param  array<string, mixed>  $nomina
     */
    public function __construct(
        private readonly array $nomina,
    ) {}

    public function title(): string
    {
        $anio = $this->nomina['anio']['anio'] ?? 'SIGI';

        return "Nomina_{$anio}";
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $anioNumero = $this->nomina['anio']['anio'] ?? '';
        $alcance = $this->nomina['alcance_etiqueta'] ?? 'Todas las secciones';
        $situacion = $this->nomina['situacion_etiqueta'] ?? 'Matriculados activos (en aula)';
        $condicion = $this->nomina['condicion_etiqueta'] ?? 'Todos los ingresos';
        $total = $this->nomina['total_estudiantes'] ?? 0;

        $filas = [
            ["I.E. Politécnico Rafael Santiago Loayza Guevara — Nómina Oficial de Matrícula {$anioNumero}"],
            ["Filtros aplicados: {$alcance} | Situación: {$situacion} | Condición: {$condicion} | Total estudiantes: {$total}"],
            [''],
            [
                'Año Escolar',
                'Grado',
                'Sección',
                'N.º Orden',
                'Código SIAGIE',
                'Tipo Doc.',
                'N.º Documento',
                'Apellido Paterno',
                'Apellido Materno',
                'Nombres',
                'Condición Ingreso',
                'Situación',
                'Fecha Matrícula',
                'Apoderado',
                'Teléfono Apoderado',
                'Dirección',
            ],
        ];

        $etiquetasCondicion = [
            'nuevo' => 'Nuevo ingresante',
            'ratificacion' => 'Continuador',
            'traslado' => 'Traslado externo',
        ];

        foreach ($this->nomina['grupos'] ?? [] as $grupo) {
            foreach ($grupo['estudiantes'] as $est) {
                $tipoMat = (string) ($est['tipo_matricula'] ?? '');
                $filas[] = [
                    $anioNumero,
                    $grupo['grado'],
                    $grupo['letra'],
                    $est['nro_orden'],
                    $est['codigo_siagie'] ?? '',
                    $est['tipo_documento'] ? mb_strtoupper((string) $est['tipo_documento']) : '',
                    $est['numero_documento'] ?? '',
                    $est['apellido_paterno'],
                    $est['apellido_materno'] ?? '',
                    $est['nombres'],
                    $etiquetasCondicion[$tipoMat] ?? $tipoMat,
                    ucfirst((string) ($est['estado_matricula'] ?? '')),
                    $est['fecha_matricula'] ?? '',
                    $est['apoderado_nombre'] ?? '',
                    $est['apoderado_telefono'] ?? '',
                    $est['direccion'] ?? '',
                ];
            }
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

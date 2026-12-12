<?php

namespace App\Modules\GestionTalleres\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class NominaEspecialidadExport extends DefaultValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithStyles, WithTitle
{
    /** @var list<int> */
    private array $filasEncabezadoTabla = [];

    /** @var list<int> */
    private array $filasSubtituloBloque = [];

    /**
     * @param  array<string, mixed>  $nomina
     */
    public function __construct(
        private readonly array $nomina,
    ) {}

    public function title(): string
    {
        $anio = $this->nomina['anio']['anio'] ?? 'SIGI';

        return "Nomina_Especialidad_{$anio}";
    }

    public function bindValue(Cell $cell, $value): bool
    {
        // Conservar ceros a la izquierda en NUMERO DE DOCUMENTO (C) y CODIGO DEL ESTUDIANTE 14 digitos (D)
        if (is_string($value) && $value !== '' && in_array($cell->getColumn(), ['C', 'D'], true)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    /**
     * @return list<list<mixed>>
     */
    public function array(): array
    {
        $this->filasEncabezadoTabla = [];
        $this->filasSubtituloBloque = [];

        $titulo = (string) ($this->nomina['titulo'] ?? 'Estudiantes por grado, sección y especialidad ocupacional');
        $emitidoEn = (string) ($this->nomina['emitido_en'] ?? now()->format('d/m/Y H:i'));
        $inst = $this->nomina['institucion'] ?? [];
        $filtros = $this->nomina['filtros_etiqueta'] ?? [];
        $totales = $this->nomina['totales'] ?? [];

        $esSeccionUnica = (bool) ($filtros['es_seccion_unica'] ?? false);
        $gradoTexto = (string) ($filtros['grado'] ?? 'TODOS');
        $seccionTexto = (string) ($filtros['seccion'] ?? 'TODAS');
        $tallerTexto = $filtros['taller'] ?? null;

        $filaContexto = [
            "GRADO: {$gradoTexto}",
            "SECCIÓN: {$seccionTexto}",
            $tallerTexto !== null ? "ESPECIALIDAD / TALLER: {$tallerTexto}" : '',
            'TOTAL ESTUDIANTES: '.(int) ($totales['estudiantes'] ?? 0),
        ];

        $filas = [
            [$titulo, '', '', '', '', '', '', '', '', "Emisión: {$emitidoEn}"],
            [
                'CÓDIGO MODULAR: '.($inst['codigo_modular'] ?? '0636019-0'),
                '',
                'INSTITUCIÓN EDUCATIVA: '.($inst['nombre'] ?? 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA'),
                '',
                '',
                'MODALIDAD: '.($inst['modalidad'] ?? 'Educación Básica Regular'),
                '',
                'NIVEL: '.($inst['nivel'] ?? 'Secundaria'),
                'TURNO: '.($inst['turno'] ?? 'MAÑANA'),
                '',
            ],
            $filaContexto,
            [''],
        ];

        $columnas = [
            'ÍTEM',
            'TIPO DE DOCUMENTO',
            'NÚMERO DE DOCUMENTO',
            'CÓDIGO DEL ESTUDIANTE',
            'APELLIDO PATERNO',
            'APELLIDO MATERNO',
            'NOMBRES',
            'ESTADO DE MATRÍCULA',
            'ESPECIALIDAD OCUPACIONAL',
            'MÓDULO FORMATIVO',
        ];

        $grupos = $this->nomina['grupos'] ?? [];

        if ($grupos === []) {
            $filas[] = $columnas;
            $this->filasEncabezadoTabla[] = count($filas);

            return $filas;
        }

        foreach ($grupos as $indiceGrupo => $grupo) {
            if (! $esSeccionUnica) {
                if ($indiceGrupo > 0) {
                    $filas[] = [''];
                }
                $filas[] = [
                    sprintf(
                        'GRADO: %s | SECCIÓN: %s (Estudiantes: %d)',
                        $grupo['grado'] ?? '',
                        $grupo['letra'] ?? '',
                        count($grupo['estudiantes'] ?? []),
                    ),
                ];
                $this->filasSubtituloBloque[] = count($filas);
            }

            $filas[] = $columnas;
            $this->filasEncabezadoTabla[] = count($filas);

            foreach ($grupo['estudiantes'] ?? [] as $est) {
                $filas[] = [
                    (int) ($est['item'] ?? 0),
                    (string) ($est['tipo_documento'] ?? ''),
                    (string) ($est['numero_documento'] ?? ''),
                    (string) ($est['codigo_siagie'] ?? ''),
                    (string) ($est['apellido_paterno'] ?? ''),
                    (string) ($est['apellido_materno'] ?? ''),
                    (string) ($est['nombres'] ?? ''),
                    (string) ($est['estado_matricula'] ?? ''),
                    (string) ($est['especialidad_ocupacional'] ?? ''),
                    (string) ($est['modulo_formativo'] ?? ''),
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
        $estilos = [
            1 => ['font' => ['bold' => true, 'size' => 12]],
            2 => ['font' => ['bold' => true, 'size' => 10]],
            3 => ['font' => ['bold' => true, 'size' => 10]],
        ];

        foreach ($this->filasSubtituloBloque as $filaSub) {
            $estilos[$filaSub] = ['font' => ['bold' => true, 'size' => 10]];
        }

        foreach ($this->filasEncabezadoTabla as $filaHeader) {
            $estilos[$filaHeader] = ['font' => ['bold' => true, 'size' => 10]];
        }

        return $estilos;
    }
}

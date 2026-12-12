<?php

namespace App\Modules\GestionTalleres\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\StringValueBinder;

final class PlantillaImportacionTalleresExport extends StringValueBinder implements FromArray, ShouldAutoSize, WithCustomValueBinder, WithHeadings, WithTitle
{
    public function title(): string
    {
        return 'Plantilla_Talleres_SIGI';
    }

    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'Grado',
            'Sección',
            'Tipo de documento',
            'Número de documento',
            'Código del estudiante',
            'Apellido paterno',
            'Apellido materno',
            'Nombres',
            'Estado de matrícula',
            'Especialidad ocupacional',
            'Módulo formativo',
        ];
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [
            [
                '1ro',
                'A',
                'DNI',
                '70000021',
                '00000070000021',
                'ARCE',
                'CHAVEZ',
                'MARIO LEONARDO',
                'DEFINITIVA',
                'ELECTRICIDAD',
                'Mantenimiento preventivo de circuitos eléctricos domiciliarios',
            ],
            [
                '1ro',
                'A',
                'DNI',
                '70000022',
                '00000070000022',
                'GALLARDO',
                'CUÑA',
                'LEANDRO FAUSTO',
                'TRASLADADO',
                '',
                '',
            ],
        ];
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        $cell->setValueExplicit((string) ($value ?? ''), DataType::TYPE_STRING);

        return true;
    }
}

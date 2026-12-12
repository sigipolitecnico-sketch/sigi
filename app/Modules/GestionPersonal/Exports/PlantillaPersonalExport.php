<?php

namespace App\Modules\GestionPersonal\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

final class PlantillaPersonalExport implements FromArray, WithHeadings
{
    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'dni',
            'apellido_paterno',
            'apellido_materno',
            'nombres',
            'cargo',
            'especialidad',
            'condicion_laboral',
            'celular',
            'aulas_a_cargo',
            'fecha_ingreso',
            'areas_cursos',
        ];
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [
            [
                '41258963',
                'QUISPE',
                'MAMANI',
                'JORGE LUIS',
                'Docente',
                'Mecánica de Producción',
                'nombrado',
                '959123456',
                '',
                '2021-03-01',
                'Educación para el Trabajo:24; Tutoría:2',
            ],
            [
                '',
                'VALDIVIA',
                'CARPIO',
                'ELENA ROSA',
                'Auxiliar de Educación',
                'Secundaria',
                'contratado',
                '958654321',
                '1ro A, 1ro B, 2do A',
                '2026-03-02',
                '',
            ],
        ];
    }
}

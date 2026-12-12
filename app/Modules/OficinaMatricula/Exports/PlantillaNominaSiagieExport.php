<?php

namespace App\Modules\OficinaMatricula\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

final class PlantillaNominaSiagieExport implements FromArray, WithHeadings
{
    /**
     * @return list<string>
     */
    public function headings(): array
    {
        return [
            'codigo_siagie',
            'tipo_documento',
            'numero_documento',
            'apellido_paterno',
            'apellido_materno',
            'nombres',
            'grado',
            'seccion',
            'tipo_matricula',
            'direccion',
            'apoderado_apellidos',
            'apoderado_nombres',
            'apoderado_tipo_documento',
            'apoderado_numero_documento',
            'apoderado_telefono',
        ];
    }

    /**
     * @return list<list<string>>
     */
    public function array(): array
    {
        return [
            [
                '20260012345678',
                'dni',
                '75412369',
                'CONDORI',
                'CCAMA',
                'LUIS ALBERTO',
                '1ro',
                'A',
                'nuevo',
                'Av. Jesús 415 - Cercado',
                'CONDORI QUISPE',
                'MARIO ROBERTO',
                'dni',
                '41258741',
                '959112233',
            ],
            [
                '',
                'ce',
                'CE00987654',
                'RODRIGUEZ',
                'PEREZ',
                'VALENTINA SOFIA',
                '2do',
                'B',
                'traslado',
                'Urb. Miraflores Calle 3',
                'PEREZ GOMEZ',
                'CAROLINA',
                'ce',
                'CE00456123',
                '958445566',
            ],
        ];
    }
}

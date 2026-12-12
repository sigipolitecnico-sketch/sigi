<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;

final class ModuloFormativo extends BaseModel
{
    protected $table = 'modulos_formativos';

    protected $fillable = [
        'anio_escolar_id',
        'taller_id',
        'grado_id',
        'nombre',
        'descripcion',
        'activo',
        'creado_por',
        'actualizado_por',
    ];

    protected function casts(): array
    {
        return [
            'anio_escolar_id' => 'integer',
            'taller_id' => 'integer',
            'grado_id' => 'integer',
            'activo' => 'boolean',
        ];
    }
}

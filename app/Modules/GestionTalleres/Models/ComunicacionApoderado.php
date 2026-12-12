<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;

/**
 * Tabla inmutable (ProtegeBorrado::soloAgregar).
 */
final class ComunicacionApoderado extends BaseModel
{
    public $timestamps = false;

    protected $table = 'comunicaciones_apoderado';

    protected $fillable = [
        'estudiante_id',
        'anio_escolar_id',
        'apoderado_id',
        'telefono_destino',
        'canal',
        'asunto',
        'mensaje',
        'usuario_id',
        'enviada_en',
    ];

    protected function casts(): array
    {
        return [
            'estudiante_id' => 'integer',
            'anio_escolar_id' => 'integer',
            'apoderado_id' => 'integer',
            'usuario_id' => 'integer',
            'enviada_en' => 'datetime',
        ];
    }

    protected function usaAutoria(): bool
    {
        return false;
    }

    protected function registraAuditoria(): bool
    {
        return false;
    }
}

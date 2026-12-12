<?php

namespace App\Modules\OficinaMatricula\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class DerivacionDocumento extends BaseModel
{
    protected $table = 'derivacion_documentos';

    protected $fillable = [
        'anio_escolar_id',
        'numero',
        'fecha_ingreso',
        'documento',
        'interesado_personal_id',
        'interesado_apoderado_id',
        'interesado_texto',
        'tipo_documento',
        'asunto',
        'destino',
        'fecha_derivacion',
        'observacion',
        'anulado_por',
        'anulado_en',
        'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'numero' => 'integer',
            'fecha_ingreso' => 'date',
            'fecha_derivacion' => 'date',
            'anulado_en' => 'datetime',
        ];
    }

    public function interesadoApoderado(): BelongsTo
    {
        return $this->belongsTo(Apoderado::class, 'interesado_apoderado_id');
    }

    public function estaAnulada(): bool
    {
        return $this->anulado_en !== null;
    }
}

<?php

namespace App\Modules\OficinaMatricula\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

final class Matricula extends BaseModel
{
    protected $table = 'matriculas';

    protected $fillable = [
        'estudiante_id',
        'anio_escolar_id',
        'seccion_id',
        'tipo',
        'estado',
        'fecha_matricula',
        'observacion',
        'anulado_por',
        'anulado_en',
        'motivo_anulacion',
    ];

    protected function casts(): array
    {
        return [
            'fecha_matricula' => 'date',
            'anulado_en' => 'datetime',
        ];
    }

    public function estudiante(): BelongsTo
    {
        return $this->belongsTo(Estudiante::class, 'estudiante_id');
    }

    public function estaAnulada(): bool
    {
        return $this->estado === 'anulada' || $this->anulado_en !== null;
    }
}

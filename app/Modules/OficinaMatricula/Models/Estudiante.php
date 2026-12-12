<?php

namespace App\Modules\OficinaMatricula\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Estudiante extends BaseModel
{
    protected $table = 'estudiantes';

    protected $fillable = [
        'apellido_paterno',
        'apellido_materno',
        'nombres',
        'tipo_documento',
        'numero_documento',
        'codigo_siagie',
        'apoderado_id',
        'direccion',
        'estado',
        'fecha_salida',
        'motivo_salida',
    ];

    protected function casts(): array
    {
        return [
            'fecha_salida' => 'date',
        ];
    }

    public function apoderado(): BelongsTo
    {
        return $this->belongsTo(Apoderado::class, 'apoderado_id');
    }

    public function matriculas(): HasMany
    {
        return $this->hasMany(Matricula::class, 'estudiante_id');
    }

    public function apellidosCompletos(): string
    {
        return trim($this->apellido_paterno.($this->apellido_materno ? ' '.$this->apellido_materno : ''));
    }

    public function nombreCompleto(): string
    {
        return $this->apellidosCompletos().', '.$this->nombres;
    }
}

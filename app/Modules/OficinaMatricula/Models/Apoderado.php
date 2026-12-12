<?php

namespace App\Modules\OficinaMatricula\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class Apoderado extends BaseModel
{
    protected $table = 'apoderados';

    protected $fillable = [
        'apellidos',
        'nombres',
        'tipo_documento',
        'numero_documento',
        'telefono',
        'activo',
    ];

    protected function casts(): array
    {
        return [
            'activo' => 'boolean',
        ];
    }

    public function estudiantes(): HasMany
    {
        return $this->hasMany(Estudiante::class, 'apoderado_id');
    }

    public function nombreCompleto(): string
    {
        return trim("{$this->apellidos}, {$this->nombres}", ', ');
    }
}

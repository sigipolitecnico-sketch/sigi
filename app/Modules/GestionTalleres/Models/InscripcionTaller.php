<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class InscripcionTaller extends BaseModel
{
    protected $table = 'inscripciones_taller';

    protected $fillable = [
        'matricula_id',
        'estudiante_id',
        'anio_escolar_id',
        'taller_id',
        'origen',
        'asignado_por',
        'fecha_asignacion',
        'creado_por',
        'actualizado_por',
    ];

    protected function casts(): array
    {
        return [
            'matricula_id' => 'integer',
            'estudiante_id' => 'integer',
            'anio_escolar_id' => 'integer',
            'taller_id' => 'integer',
            'asignado_por' => 'integer',
            'fecha_asignacion' => 'date',
        ];
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoEstudiante::class, 'inscripcion_id');
    }

    public function cambios(): HasMany
    {
        return $this->hasMany(CambioTaller::class, 'inscripcion_id');
    }
}

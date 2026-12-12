<?php

namespace App\Modules\GestionPersonal\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Personal extends BaseModel
{
    protected $table = 'personal';

    protected $fillable = [
        'nombres',
        'apellido_paterno',
        'apellido_materno',
        'dni',
        'celular',
        'especialidad',
        'cargo',
        'aulas_a_cargo',
        'condicion_laboral',
        'total_horas',
        'fecha_ingreso',
        'activo',
        'fecha_cese',
        'motivo_inactivacion',
    ];

    protected $casts = [
        'total_horas' => 'integer',
        'activo' => 'boolean',
        'fecha_ingreso' => 'date',
        'fecha_cese' => 'date',
    ];

    public function areasCursos(): HasMany
    {
        return $this->hasMany(PersonalAreaCurso::class, 'personal_id');
    }

    public function areasCursosActivos(): HasMany
    {
        return $this->hasMany(PersonalAreaCurso::class, 'personal_id')
            ->where('activo', true)
            ->orderBy('id');
    }

    public function nombreCompleto(): string
    {
        $apellidos = trim($this->apellido_paterno.($this->apellido_materno ? ' '.$this->apellido_materno : ''));

        return $apellidos !== '' ? "{$apellidos}, {$this->nombres}" : (string) $this->nombres;
    }
}

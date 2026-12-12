<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AnioEscolar extends BaseModel
{
    protected $table = 'anios_escolares';

    protected $fillable = ['anio', 'estado', 'fecha_apertura', 'fecha_cierre'];

    protected $casts = [
        'anio' => 'integer',
        'fecha_apertura' => 'date',
        'fecha_cierre' => 'date',
    ];

    public function secciones(): HasMany
    {
        return $this->hasMany(Seccion::class, 'anio_escolar_id');
    }

    public function asignacionesJefeTaller(): HasMany
    {
        return $this->hasMany(AsignacionJefeTaller::class, 'anio_escolar_id');
    }
}

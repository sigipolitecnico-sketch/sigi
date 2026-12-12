<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Taller extends BaseModel
{
    protected $table = 'talleres';

    protected $fillable = ['codigo', 'nombre', 'activo'];

    protected $casts = [
        'activo' => 'boolean',
    ];

    public function asignacionesJefe(): HasMany
    {
        return $this->hasMany(AsignacionJefeTaller::class, 'taller_id');
    }
}

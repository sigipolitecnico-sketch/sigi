<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AsignacionJefeTaller extends BaseModel
{
    protected $table = 'asignaciones_jefe_taller';

    protected $fillable = [
        'anio_escolar_id',
        'taller_id',
        'usuario_id',
        'fecha_inicio',
        'fecha_fin',
        'motivo',
    ];

    protected $casts = [
        'anio_escolar_id' => 'integer',
        'taller_id' => 'integer',
        'usuario_id' => 'integer',
        'fecha_inicio' => 'date',
        'fecha_fin' => 'date',
    ];

    public function anioEscolar(): BelongsTo
    {
        return $this->belongsTo(AnioEscolar::class, 'anio_escolar_id');
    }

    public function taller(): BelongsTo
    {
        return $this->belongsTo(Taller::class, 'taller_id');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }
}

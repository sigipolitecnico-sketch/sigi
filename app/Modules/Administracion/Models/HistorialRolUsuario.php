<?php

namespace App\Modules\Administracion\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HistorialRolUsuario extends BaseModel
{
    protected $table = 'historial_roles_usuario';

    protected $fillable = [
        'usuario_id',
        'rol',
        'fecha_inicio',
        'fecha_fin',
        'asignado_por',
        'retirado_por',
        'motivo_retiro',
    ];

    protected $casts = [
        'usuario_id' => 'integer',
        'asignado_por' => 'integer',
        'retirado_por' => 'integer',
        'fecha_inicio' => 'datetime',
        'fecha_fin' => 'datetime',
    ];

    /** La tabla usa asignado_por y retirado_por en vez de creado_por / actualizado_por. */
    protected function usaAutoria(): bool
    {
        return false;
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'usuario_id');
    }

    public function asignadoPorUsuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'asignado_por');
    }

    public function retiradoPorUsuario(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'retirado_por');
    }
}

<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tabla inmutable (ProtegeBorrado::soloAgregar).
 */
final class CambioTaller extends BaseModel
{
    public $timestamps = false;

    protected $table = 'cambios_taller';

    protected $fillable = [
        'inscripcion_id',
        'taller_origen_id',
        'taller_destino_id',
        'seccion_origen_id',
        'seccion_destino_id',
        'fecha_cambio',
        'motivo',
        'transferencia_cuota',
        'registrado_por',
        'creado_en',
    ];

    protected function casts(): array
    {
        return [
            'inscripcion_id' => 'integer',
            'taller_origen_id' => 'integer',
            'taller_destino_id' => 'integer',
            'seccion_origen_id' => 'integer',
            'seccion_destino_id' => 'integer',
            'fecha_cambio' => 'date',
            'transferencia_cuota' => 'boolean',
            'registrado_por' => 'integer',
            'creado_en' => 'datetime',
        ];
    }

    protected function usaAutoria(): bool
    {
        return false;
    }

    protected function registraAuditoria(): bool
    {
        return false;
    }

    public function inscripcion(): BelongsTo
    {
        return $this->belongsTo(InscripcionTaller::class, 'inscripcion_id');
    }
}

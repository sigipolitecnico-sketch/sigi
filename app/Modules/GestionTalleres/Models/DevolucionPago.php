<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Devolución de dinero de un pago. Tabla inmutable (ProtegeBorrado::soloAgregar).
 */
final class DevolucionPago extends BaseModel
{
    public $timestamps = false;

    protected $table = 'devoluciones_pago';

    protected $fillable = [
        'pago_estudiante_id',
        'monto',
        'fecha',
        'motivo',
        'sigue_debiendo',
        'constancia_ubicacion',
        'constancia_nombre',
        'constancia_mime',
        'registrado_por',
        'creado_en',
    ];

    protected function casts(): array
    {
        return [
            'pago_estudiante_id' => 'integer',
            'monto' => 'decimal:2',
            'fecha' => 'date',
            'sigue_debiendo' => 'boolean',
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

    public function pago(): BelongsTo
    {
        return $this->belongsTo(PagoEstudiante::class, 'pago_estudiante_id');
    }
}

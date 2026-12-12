<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

final class PagoEstudiante extends BaseModel
{
    protected $table = 'pagos_estudiante';

    protected $fillable = [
        'inscripcion_id',
        'concepto_pago_id',
        'es_pago_anio_anterior',
        'cuenta_en_estadisticas',
        'anulado_en',
        'anulado_por',
        'motivo_anulacion',
        'estudiante_id',
        'anio_recaudacion_id',
        'anio_correspondiente',
        'grado_correspondiente_id',
        'taller_correspondiente_id',
        'concepto_libre_nombre',
        'monto',
        'estado',
        'voucher_numero',
        'voucher_fecha',
        'monto_pagado',
        'regularizado_en_anio_cerrado',
        'transferido_a_id',
        'evidencia_drive_id',
        'evidencia_nombre',
        'evidencia_mime',
        'evidencia_estado',
        'evidencia_temp_path',
        'nota',
        'creado_por',
        'actualizado_por',
    ];

    protected function casts(): array
    {
        return [
            'inscripcion_id' => 'integer',
            'concepto_pago_id' => 'integer',
            'es_pago_anio_anterior' => 'boolean',
            'cuenta_en_estadisticas' => 'boolean',
            'anulado_en' => 'datetime',
            'anulado_por' => 'integer',
            'estudiante_id' => 'integer',
            'anio_recaudacion_id' => 'integer',
            'anio_correspondiente' => 'integer',
            'grado_correspondiente_id' => 'integer',
            'taller_correspondiente_id' => 'integer',
            'monto' => 'decimal:2',
            'voucher_fecha' => 'date',
            'monto_pagado' => 'decimal:2',
            'regularizado_en_anio_cerrado' => 'boolean',
            'transferido_a_id' => 'integer',
        ];
    }

    public function inscripcion(): BelongsTo
    {
        return $this->belongsTo(InscripcionTaller::class, 'inscripcion_id');
    }

    public function concepto(): BelongsTo
    {
        return $this->belongsTo(ConceptoPago::class, 'concepto_pago_id');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionPago::class, 'pago_estudiante_id')->orderBy('id');
    }

    public function transferidoA(): BelongsTo
    {
        return $this->belongsTo(self::class, 'transferido_a_id');
    }

    public function saldoPendiente(): float
    {
        if ($this->estado === 'deuda') {
            return round(max(0.0, (float) $this->monto), 2);
        }

        if ($this->estado === 'parcial') {
            $abonado = $this->monto_pagado !== null ? (float) $this->monto_pagado : 0.0;

            return round(max(0.0, (float) $this->monto - $abonado), 2);
        }

        return 0.0;
    }

    public static function resolverEstadoPorMonto(float $montoBase, float $montoPagado): string
    {
        $base = round($montoBase, 2);
        $abonado = round($montoPagado, 2);

        if ($base <= 0.0 || $abonado >= $base) {
            return 'pagado';
        }

        return 'parcial';
    }
}

<?php

namespace App\Modules\GestionTalleres\Models;

use App\Modules\Shared\Models\BaseModel;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Conceptos y montos anuales por taller (opcionalmente acotados por grados y/o secciones).
 * Solo la Subdirectora de Talleres puede crear o editar registros aqui.
 */
final class ConceptoPago extends BaseModel
{
    protected $table = 'conceptos_pago';

    protected $fillable = [
        'anio_escolar_id',
        'taller_id',
        'grado_ids',
        'seccion_ids',
        'nombre',
        'monto',
        'orden',
        'activo',
        'creado_por',
        'actualizado_por',
    ];

    protected function casts(): array
    {
        return [
            'anio_escolar_id' => 'integer',
            'taller_id' => 'integer',
            'grado_ids' => 'array',
            'seccion_ids' => 'array',
            'monto' => 'decimal:2',
            'orden' => 'integer',
            'activo' => 'boolean',
        ];
    }

    public function pagos(): HasMany
    {
        return $this->hasMany(PagoEstudiante::class, 'concepto_pago_id');
    }

    /**
     * Determina si el concepto aplica a un estudiante segun su grado (Taller + Grado).
     * Si grado_ids esta vacio/null, aplica a todos los grados del taller.
     */
    public function aplicaAMatricula(?int $gradoId, ?int $seccionId = null): bool
    {
        $grados = array_values(array_filter(array_map('intval', is_array($this->grado_ids) ? $this->grado_ids : []), fn (int $id) => $id > 0));

        if ($grados === []) {
            return true;
        }

        return $gradoId !== null && in_array($gradoId, $grados, true);
    }
}

<?php

namespace App\Modules\GestionTalleres\Policies;

use App\Modules\GestionTalleres\Models\ConceptoPago;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;

/**
 * Separacion estricta (AGENTS.md seccion 7):
 * SOLO la Subdirectora gestiona conceptos de pago y montos (talleres.conceptos.gestionar).
 */
final class ConceptoPagoPolicy
{
    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.ver_todos') || $usuario->can('talleres.ver_asignados');
    }

    public function manage(Authorizable $usuario, int $anioEscolarId): bool
    {
        return $usuario->can('talleres.conceptos.gestionar')
            && Gate::forUser($usuario)->allows('anio.editable', [$anioEscolarId, false]);
    }

    public function update(Authorizable $usuario, ConceptoPago $concepto): bool
    {
        return $this->manage($usuario, (int) $concepto->anio_escolar_id);
    }
}

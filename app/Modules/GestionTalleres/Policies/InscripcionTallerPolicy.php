<?php

namespace App\Modules\GestionTalleres\Policies;

use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Services\AccesoTalleresService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;

final class InscripcionTallerPolicy
{
    public function __construct(
        private readonly AccesoTalleresService $accesoTalleres,
    ) {}

    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.ver_todos') || $usuario->can('talleres.ver_asignados');
    }

    public function view(Authorizable&Authenticatable $usuario, InscripcionTaller $inscripcion): bool
    {
        return $this->accesoTalleres->puedeAccederATaller(
            $usuario,
            (int) $inscripcion->taller_id,
            (int) $inscripcion->anio_escolar_id,
        );
    }

    public function asignar(Authorizable $usuario, int $anioEscolarId): bool
    {
        return $usuario->can('talleres.asignar_taller')
            && Gate::forUser($usuario)->allows('anio.editable', [$anioEscolarId, false]);
    }

    public function cambiar(Authorizable $usuario, InscripcionTaller $inscripcion): bool
    {
        return $usuario->can('talleres.cambiar_taller')
            && Gate::forUser($usuario)->allows('anio.editable', [(int) $inscripcion->anio_escolar_id, false]);
    }

    public function verDeudores(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.deudores.ver');
    }

    public function exportarDeudores(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.deudores.exportar');
    }

    public function fichaDeudas(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.ficha_deudas') || $usuario->can('talleres.whatsapp');
    }

    public function exportarNomina(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.nomina.exportar');
    }
}

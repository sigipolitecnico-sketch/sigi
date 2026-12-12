<?php

namespace App\Modules\GestionTalleres\Policies;

use App\Modules\GestionTalleres\Models\ModuloFormativo;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;

final class ModuloFormativoPolicy
{
    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.ver_todos') || $usuario->can('talleres.ver_asignados');
    }

    public function manage(Authorizable $usuario, int $anioEscolarId): bool
    {
        return $usuario->can('talleres.modulo_formativo.gestionar')
            && Gate::forUser($usuario)->allows('anio.editable', [$anioEscolarId, false]);
    }

    public function update(Authorizable $usuario, ModuloFormativo $modulo): bool
    {
        return $this->manage($usuario, (int) $modulo->anio_escolar_id);
    }
}

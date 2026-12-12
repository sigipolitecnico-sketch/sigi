<?php

namespace App\Modules\GestionTalleres\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;

final class ComunicacionApoderadoPolicy
{
    public function registrar(Authorizable $usuario, int $anioEscolarId): bool
    {
        return $usuario->can('talleres.whatsapp')
            && Gate::forUser($usuario)->allows('anio.editable', [$anioEscolarId, false]);
    }

    public function verResumenHistorial(Authorizable $usuario): bool
    {
        return $usuario->can('talleres.whatsapp') || $usuario->can('talleres.ficha_deudas');
    }
}

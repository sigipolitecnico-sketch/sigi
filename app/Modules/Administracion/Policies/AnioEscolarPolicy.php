<?php

namespace App\Modules\Administracion\Policies;

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Usuario;

final class AnioEscolarPolicy
{
    public function viewAny(Usuario $actor): bool
    {
        return $actor->can('administracion.anios.gestionar')
            || $actor->can('administracion.estructura.gestionar');
    }

    public function gestionar(Usuario $actor, ?AnioEscolar $anioEscolar = null): bool
    {
        return $actor->can('administracion.anios.gestionar');
    }

    public function gestionarEstructura(Usuario $actor): bool
    {
        return $actor->can('administracion.estructura.gestionar');
    }
}

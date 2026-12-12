<?php

namespace App\Modules\Administracion\Policies;

use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;

final class TallerPolicy
{
    public function viewAny(Usuario $actor): bool
    {
        return $actor->can('administracion.talleres.catalogo')
            || $actor->can('administracion.jefes.asignar');
    }

    public function gestionarCatalogo(Usuario $actor, ?Taller $taller = null): bool
    {
        return $actor->can('administracion.talleres.catalogo');
    }

    public function asignarJefes(Usuario $actor): bool
    {
        return $actor->can('administracion.jefes.asignar');
    }
}

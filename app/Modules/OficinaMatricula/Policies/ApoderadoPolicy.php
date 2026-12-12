<?php

namespace App\Modules\OficinaMatricula\Policies;

use App\Modules\OficinaMatricula\Models\Apoderado;
use Illuminate\Contracts\Auth\Access\Authorizable;

final class ApoderadoPolicy
{
    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.ver') || $usuario->can('derivacion.ver');
    }

    public function create(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.crear') || $usuario->can('matricula.editar');
    }

    public function update(Authorizable $usuario, Apoderado $apoderado): bool
    {
        return $usuario->can('matricula.editar');
    }
}

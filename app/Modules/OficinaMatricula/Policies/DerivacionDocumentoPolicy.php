<?php

namespace App\Modules\OficinaMatricula\Policies;

use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;

final class DerivacionDocumentoPolicy
{
    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('derivacion.ver');
    }

    public function view(Authorizable $usuario, DerivacionDocumento $derivacion): bool
    {
        return $usuario->can('derivacion.ver');
    }

    public function exportar(Authorizable $usuario): bool
    {
        return $usuario->can('derivacion.ver');
    }

    public function create(Authorizable $usuario): bool
    {
        return $usuario->can('derivacion.registrar');
    }

    public function update(Authorizable $usuario, DerivacionDocumento $derivacion): bool
    {
        return $usuario->can('derivacion.editar')
            && Gate::forUser($usuario)->allows('anio.editable', [(int) $derivacion->anio_escolar_id]);
    }

    public function anular(Authorizable $usuario, DerivacionDocumento $derivacion): bool
    {
        return $usuario->can('derivacion.editar')
            && Gate::forUser($usuario)->allows('anio.editable', [(int) $derivacion->anio_escolar_id]);
    }
}

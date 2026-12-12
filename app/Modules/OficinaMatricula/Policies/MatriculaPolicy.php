<?php

namespace App\Modules\OficinaMatricula\Policies;

use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;

final class MatriculaPolicy
{
    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.ver');
    }

    public function view(Authorizable $usuario, Matricula $matricula): bool
    {
        return $usuario->can('matricula.ver');
    }

    public function create(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.crear');
    }

    public function update(Authorizable $usuario, Matricula $matricula): bool
    {
        return $usuario->can('matricula.editar')
            && Gate::forUser($usuario)->allows('anio.editable', [(int) $matricula->anio_escolar_id]);
    }

    public function trasladarRetirar(Authorizable $usuario, Matricula $matricula): bool
    {
        return $usuario->can('matricula.trasladar_retirar')
            && Gate::forUser($usuario)->allows('anio.editable', [(int) $matricula->anio_escolar_id]);
    }

    public function importar(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.importar');
    }

    public function exportar(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.exportar');
    }
}

<?php

namespace App\Modules\OficinaMatricula\Policies;

use App\Modules\OficinaMatricula\Models\Estudiante;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;

final class EstudiantePolicy
{
    public function viewAny(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.ver');
    }

    public function view(Authorizable $usuario, Estudiante $estudiante): bool
    {
        return $usuario->can('matricula.ver');
    }

    public function create(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.crear')
            && Gate::forUser($usuario)->allows('anio.editable');
    }

    public function update(Authorizable $usuario, Estudiante $estudiante): bool
    {
        return $usuario->can('matricula.editar')
            && Gate::forUser($usuario)->allows('anio.editable');
    }

    public function trasladarRetirar(Authorizable $usuario, Estudiante $estudiante): bool
    {
        return $usuario->can('matricula.trasladar_retirar');
    }

    public function importar(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.importar');
    }

    public function exportar(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.exportar');
    }

    public function descargarFicha(Authorizable $usuario): bool
    {
        return $usuario->can('matricula.ver') || $usuario->can('matricula.exportar');
    }
}

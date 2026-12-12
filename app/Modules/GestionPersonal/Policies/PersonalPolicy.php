<?php

namespace App\Modules\GestionPersonal\Policies;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\GestionPersonal\Models\Personal;

final class PersonalPolicy
{
    public function viewAny(Usuario $usuario): bool
    {
        return $usuario->can('personal.ver');
    }

    public function view(Usuario $usuario, Personal $personal): bool
    {
        return $usuario->can('personal.ver');
    }

    public function create(Usuario $usuario): bool
    {
        return $usuario->can('personal.gestionar');
    }

    public function update(Usuario $usuario, Personal $personal): bool
    {
        return $usuario->can('personal.gestionar');
    }

    public function inactivar(Usuario $usuario, Personal $personal): bool
    {
        return $usuario->can('personal.gestionar');
    }

    public function reactivar(Usuario $usuario, Personal $personal): bool
    {
        return $usuario->can('personal.gestionar');
    }

    public function importar(Usuario $usuario): bool
    {
        return $usuario->can('personal.importar');
    }
}

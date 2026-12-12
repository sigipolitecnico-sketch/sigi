<?php

namespace App\Modules\Administracion\Policies;

use App\Modules\Administracion\Models\Usuario;

final class UsuarioPolicy
{
    public function viewAny(Usuario $actor): bool
    {
        return $actor->can('administracion.usuarios.gestionar');
    }

    public function create(Usuario $actor): bool
    {
        return $actor->can('administracion.usuarios.gestionar');
    }

    public function cambiarEstado(Usuario $actor, Usuario $objetivo): bool
    {
        return $actor->can('administracion.usuarios.gestionar');
    }

    public function asignarRoles(Usuario $actor, Usuario $objetivo): bool
    {
        return $actor->can('administracion.roles.asignar');
    }

    public function gestionarCredenciales(Usuario $actor, Usuario $objetivo): bool
    {
        return $actor->can('administracion.credenciales.gestionar');
    }

    public function forzarCierreSesion(Usuario $actor, Usuario $objetivo): bool
    {
        return $actor->can('administracion.sesiones.forzar_cierre');
    }
}

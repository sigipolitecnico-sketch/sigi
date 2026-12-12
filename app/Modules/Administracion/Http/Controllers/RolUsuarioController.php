<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\AsignarRolUsuarioRequest;
use App\Modules\Administracion\Http\Requests\RetirarRolUsuarioRequest;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\RolesUsuarioService;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Http\RedirectResponse;

final class RolUsuarioController extends Controller
{
    public function __construct(
        private readonly RolesUsuarioService $rolesService,
    ) {}

    public function asignar(AsignarRolUsuarioRequest $request, Usuario $usuario): RedirectResponse
    {
        $rol = (string) $request->validated('rol');
        $this->rolesService->asignarRol($usuario, $rol);

        $etiqueta = Permisos::ROLES[$rol] ?? $rol;

        return back()->with('exito', "Rol '{$etiqueta}' asignado a '{$usuario->usuario}'.");
    }

    public function retirar(RetirarRolUsuarioRequest $request, Usuario $usuario): RedirectResponse
    {
        $datos = $request->validated();
        $rol = (string) $datos['rol'];

        $actualizado = $this->rolesService->retirarRol(
            $usuario,
            $rol,
            (string) $datos['motivo_retiro'],
        );

        $etiqueta = Permisos::ROLES[$rol] ?? $rol;
        $avisoSinRoles = $actualizado->motivo_bloqueo === 'sin_roles'
            ? ' La cuenta quedó bloqueada automáticamente al no conservar roles vigentes.'
            : '';

        return back()->with('exito', "Rol '{$etiqueta}' retirado y cerrado en el historial.{$avisoSinRoles}");
    }
}

<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\ActualizarCredencialesRequest;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\CredencialesUsuarioService;
use Illuminate\Http\RedirectResponse;

final class CredencialesUsuarioController extends Controller
{
    public function __construct(
        private readonly CredencialesUsuarioService $credencialesService,
    ) {}

    public function update(ActualizarCredencialesRequest $request, Usuario $usuario): RedirectResponse
    {
        $datos = $request->validated();

        $actualizado = $this->credencialesService->actualizar(
            $usuario,
            (string) $datos['usuario'],
            $datos['password'] ?? null,
            (bool) ($datos['cerrar_sesiones'] ?? false),
            $datos['motivo'] ?? null,
        );

        return back()->with('exito', "Credenciales de '{$actualizado->usuario}' actualizadas para su entrega al trabajador.");
    }
}

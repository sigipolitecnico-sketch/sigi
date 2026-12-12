<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\BloquearUsuarioRequest;
use App\Modules\Administracion\Http\Requests\DesbloquearUsuarioRequest;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\EstadoCuentaUsuarioService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class EstadoCuentaUsuarioController extends Controller
{
    public function __construct(
        private readonly EstadoCuentaUsuarioService $estadoCuentaService,
    ) {}

    public function bloquear(BloquearUsuarioRequest $request, Usuario $usuario): RedirectResponse
    {
        $this->estadoCuentaService->bloquearManual(
            $usuario,
            $request->validated('observacion'),
        );

        return back()->with('exito', "Cuenta '{$usuario->usuario}' bloqueada manualmente.");
    }

    public function desbloquear(DesbloquearUsuarioRequest $request, Usuario $usuario): RedirectResponse
    {
        $this->estadoCuentaService->desbloquear(
            $usuario,
            $request->validated('observacion'),
        );

        return back()->with('exito', "Cuenta '{$usuario->usuario}' desbloqueada y habilitada.");
    }

    public function forzarCierreSesion(Request $request, Usuario $usuario): RedirectResponse
    {
        Gate::authorize('forzarCierreSesion', $usuario);

        $this->estadoCuentaService->forzarCierreSesion($usuario);

        if ($request->user()?->id === $usuario->id) {
            $request->session()->put('cierre_forzado_conocido', $usuario->fresh()?->cierre_forzado_en?->getTimestamp());
        }

        return back()->with('exito', "Se ordenó el cierre inmediato de las sesiones anteriores de '{$usuario->usuario}'.");
    }
}

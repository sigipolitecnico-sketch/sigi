<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\IniciarSesionRequest;
use App\Modules\Administracion\Services\AutenticacionService;
use App\Modules\Administracion\Services\ContextoSesionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class SesionController extends Controller
{
    public function __construct(
        private readonly AutenticacionService $autenticacion,
        private readonly ContextoSesionService $contextoSesion,
    ) {}

    public function create(): Response
    {
        return Inertia::render('Auth/Login');
    }

    public function store(IniciarSesionRequest $request): RedirectResponse
    {
        $usuario = $this->autenticacion->autenticar(
            $request,
            $request->string('usuario')->toString(),
            $request->string('password')->toString(),
        );

        return redirect()->intended($this->contextoSesion->rutaInicialPara($usuario));
    }

    public function destroy(Request $request): RedirectResponse
    {
        $this->autenticacion->cerrarSesion($request);

        return redirect()->route('login');
    }
}

<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\CambiarAnioEscolarRequest;
use App\Modules\Administracion\Http\Requests\CambiarRolActivoRequest;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\ContextoSesionService;
use Illuminate\Http\RedirectResponse;

final class ContextoSesionController extends Controller
{
    public function __construct(
        private readonly ContextoSesionService $contextoSesion,
    ) {}

    public function cambiarRol(CambiarRolActivoRequest $request): RedirectResponse
    {
        /** @var Usuario $usuario */
        $usuario = $request->user();

        $this->contextoSesion->cambiarRolActivo(
            $request,
            $usuario,
            $request->string('rol')->toString(),
        );

        return redirect()->to($this->contextoSesion->rutaInicialPara($usuario));
    }

    public function cambiarAnio(CambiarAnioEscolarRequest $request): RedirectResponse
    {
        $this->contextoSesion->cambiarAnioEscolar(
            $request,
            $request->integer('anio_escolar_id'),
        );

        return back();
    }
}

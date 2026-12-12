<?php

namespace App\Modules\GestionPersonal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GestionPersonal\Http\Requests\InactivarPersonalRequest;
use App\Modules\GestionPersonal\Http\Requests\ReactivarPersonalRequest;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Services\EstadoPersonalService;
use Illuminate\Http\RedirectResponse;

final class EstadoPersonalController extends Controller
{
    public function __construct(
        private readonly EstadoPersonalService $estadoPersonal,
    ) {}

    public function inactivar(InactivarPersonalRequest $request, Personal $personal): RedirectResponse
    {
        $datos = $request->validated();

        $this->estadoPersonal->inactivar(
            $personal,
            (string) $datos['fecha_cese'],
            $datos['motivo_inactivacion'] ?? null,
        );

        return back()->with('exito', "La ficha de {$personal->nombreCompleto()} pasó a estado inactivo.");
    }

    public function reactivar(ReactivarPersonalRequest $request, Personal $personal): RedirectResponse
    {
        $datos = $request->validated();

        $this->estadoPersonal->reactivar($personal, $datos['motivo'] ?? null);

        return back()->with('exito', "La ficha de {$personal->nombreCompleto()} fue reactivada.");
    }
}

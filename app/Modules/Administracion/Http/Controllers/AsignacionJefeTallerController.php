<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\AsignarJefeTallerRequest;
use App\Modules\Administracion\Http\Requests\FinalizarAsignacionJefeRequest;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Services\AsignacionJefeTallerService;
use Illuminate\Http\RedirectResponse;

final class AsignacionJefeTallerController extends Controller
{
    public function __construct(
        private readonly AsignacionJefeTallerService $asignacionService,
    ) {}

    public function store(AsignarJefeTallerRequest $request, AnioEscolar $anioEscolar): RedirectResponse
    {
        $datos = $request->validated();

        $this->asignacionService->asignar(
            (int) $anioEscolar->id,
            (int) $datos['taller_id'],
            (int) $datos['usuario_id'],
            (string) $datos['fecha_inicio'],
            $datos['motivo'] ?? null,
        );

        return back()->with('exito', "Asignación de Jefe de Taller registrada para el año {$anioEscolar->anio}.");
    }

    public function finalizar(
        FinalizarAsignacionJefeRequest $request,
        AnioEscolar $anioEscolar,
        AsignacionJefeTaller $asignacion,
    ): RedirectResponse {
        abort_unless((int) $asignacion->anio_escolar_id === (int) $anioEscolar->id, 404);

        $datos = $request->validated();

        $this->asignacionService->finalizar(
            $asignacion,
            (string) $datos['fecha_fin'],
            $datos['motivo'] ?? null,
        );

        return back()->with('exito', 'Asignación cerrada en el historial con fecha de fin.');
    }
}

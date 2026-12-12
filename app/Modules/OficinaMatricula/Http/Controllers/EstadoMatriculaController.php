<?php

namespace App\Modules\OficinaMatricula\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\OficinaMatricula\Http\Requests\CambiarEstadoMatriculaRequest;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Services\EstadoMatriculaService;
use Illuminate\Http\RedirectResponse;

final class EstadoMatriculaController extends Controller
{
    public function __construct(
        private readonly EstadoMatriculaService $estadoMatricula,
    ) {}

    public function cambiarEstado(CambiarEstadoMatriculaRequest $request, Matricula $matricula): RedirectResponse
    {
        $datos = $request->validated();

        $actualizada = $this->estadoMatricula->cambiarEstadoSalida(
            matricula: $matricula,
            nuevoEstado: (string) $datos['estado'],
            fechaSalida: (string) $datos['fecha_salida'],
            motivo: (string) $datos['motivo'],
        );

        $nombre = $actualizada->estudiante?->nombreCompleto() ?? 'Estudiante';
        $etiqueta = $datos['estado'] === 'trasladado' ? 'trasladado' : 'retirado';

        return redirect()
            ->back()
            ->with('exito', "Se marcó a {$nombre} como {$etiqueta} conservando su historial.");
    }
}

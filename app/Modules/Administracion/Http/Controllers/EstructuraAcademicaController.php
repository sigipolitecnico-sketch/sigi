<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\ActualizarGradoRequest;
use App\Modules\Administracion\Http\Requests\ActualizarSeccionRequest;
use App\Modules\Administracion\Http\Requests\CrearSeccionRequest;
use App\Modules\Administracion\Http\Requests\GenerarLoteSeccionesRequest;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Services\EstructuraAcademicaService;
use Illuminate\Http\RedirectResponse;

final class EstructuraAcademicaController extends Controller
{
    public function __construct(
        private readonly EstructuraAcademicaService $estructuraService,
    ) {}

    public function actualizarGrado(ActualizarGradoRequest $request, Grado $grado): RedirectResponse
    {
        $datos = $request->validated();

        $this->estructuraService->actualizarGrado(
            $grado,
            (string) $datos['nombre'],
            (bool) $datos['activo'],
        );

        return back()->with('exito', "Grado {$grado->numero}.º actualizado correctamente.");
    }

    public function crearSeccion(CrearSeccionRequest $request, AnioEscolar $anioEscolar): RedirectResponse
    {
        $datos = $request->validated();

        $creada = $this->estructuraService->crearSeccion(
            (int) $anioEscolar->id,
            (int) $datos['grado_id'],
            (string) $datos['letra'],
        );

        return back()->with('exito', "Sección {$creada->letra} habilitada para el año {$anioEscolar->anio}.");
    }

    public function actualizarSeccion(
        ActualizarSeccionRequest $request,
        AnioEscolar $anioEscolar,
        Seccion $seccion,
    ): RedirectResponse {
        abort_unless((int) $seccion->anio_escolar_id === (int) $anioEscolar->id, 404);

        $datos = $request->validated();

        $actualizada = $this->estructuraService->actualizarSeccion(
            $seccion,
            (string) $datos['letra'],
            (bool) $datos['activo'],
        );

        return back()->with('exito', "Sección {$actualizada->letra} actualizada.");
    }

    public function generarLoteSecciones(
        GenerarLoteSeccionesRequest $request,
        AnioEscolar $anioEscolar,
    ): RedirectResponse {
        $datos = $request->validated();

        $afectadas = $this->estructuraService->generarLoteSecciones(
            (int) $anioEscolar->id,
            (string) $datos['letra_hasta'],
            isset($datos['grado_id']) ? (int) $datos['grado_id'] : null,
        );

        return back()->with('exito', "Estructura actualizada: {$afectadas} secciones habilitadas para el año {$anioEscolar->anio}.");
    }
}

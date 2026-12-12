<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Http\Requests\AsignarTallerInicialRequest;
use App\Modules\GestionTalleres\Http\Requests\CambiarTallerEstudianteRequest;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Services\CambiarTallerService;
use App\Modules\GestionTalleres\Services\DirectorioTalleresService;
use App\Modules\GestionTalleres\Services\InscripcionTallerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class InscripcionTallerController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly DirectorioTalleresService $directorio,
        private readonly InscripcionTallerService $inscripcionService,
        private readonly CambiarTallerService $cambiarTallerService,
    ) {}

    public function pendientes(Request $request): Response
    {
        abort_unless($request->user()?->can('talleres.asignar_taller') === true, 403);

        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anio = ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
        $anioId = (int) ($anio['id'] ?? 0);

        $secciones = $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [];

        return Inertia::render('GestionTalleres/Asignacion/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresActivos' => $this->talleresCatalogo->talleresActivos(),
            'grados' => $this->anioEscolarService->gradosActivos(),
            'secciones' => $secciones,
            'pendientes' => $this->directorio->estudiantesPendientesAsignacion($anioId),
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function cambios(Request $request): Response
    {
        abort_unless($request->user()?->can('talleres.cambiar_taller') === true, 403);

        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anio = ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
        $anioId = (int) ($anio['id'] ?? 0);

        $datos = $this->directorio->datosCambiosDelAnio($anioId);

        return Inertia::render('GestionTalleres/Cambios/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresActivos' => $this->talleresCatalogo->talleresActivos(),
            'grados' => $this->anioEscolarService->gradosActivos(),
            'secciones' => $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [],
            'inscritos' => $datos['inscritos'],
            'cambios' => $datos['cambios'],
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function store(AsignarTallerInicialRequest $request): RedirectResponse
    {
        $this->inscripcionService->asignarInicial(
            $request->validated(),
            (int) $request->user()->id,
        );

        return redirect()
            ->back()
            ->with('exito', 'Taller técnico asignado correctamente al estudiante.');
    }

    public function cambiar(CambiarTallerEstudianteRequest $request, InscripcionTaller $inscripcion): RedirectResponse
    {
        Gate::authorize('cambiar', $inscripcion);

        $this->cambiarTallerService->cambiar(
            $inscripcion,
            $request->validated(),
            (int) $request->user()->id,
        );

        return redirect()
            ->back()
            ->with('exito', 'Cambio de taller registrado con trazabilidad completa.');
    }
}

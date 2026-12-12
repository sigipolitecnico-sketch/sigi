<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\CambiarEstadoTallerRequest;
use App\Modules\Administracion\Http\Requests\GuardarTallerRequest;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Services\AsignacionJefeTallerService;
use App\Modules\Administracion\Services\CatalogoTalleresService;
use App\Modules\Administracion\Services\CicloAnioEscolarService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class CatalogoTallerController extends Controller
{
    public function __construct(
        private readonly CatalogoTalleresService $catalogoService,
        private readonly AsignacionJefeTallerService $asignacionService,
        private readonly CicloAnioEscolarService $cicloAnioService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Taller::class);

        $anios = $this->cicloAnioService->listarConResumen();
        $anioConsultaId = (int) ($request->query('anio_id') ?: $request->session()->get('anio_escolar_id', 0));

        $anioSeleccionado = collect($anios)->firstWhere('id', $anioConsultaId)
            ?? collect($anios)->firstWhere('estado', 'activo')
            ?? ($anios[0] ?? null);

        $datosAsignacion = $this->asignacionService->datosDelAnio((int) ($anioSeleccionado['id'] ?? 0));

        return Inertia::render('Administracion/Talleres/Index', [
            'moduloActual' => 'administracion',
            'seccionActiva' => 'talleres',
            'talleres' => $this->catalogoService->listar(),
            'aniosEscolares' => $anios,
            'anioAsignacion' => $anioSeleccionado,
            'asignacionesVigentes' => $datosAsignacion['asignaciones_vigentes'],
            'historialAsignaciones' => $datosAsignacion['historial_cerrado'],
            'jefesElegibles' => $datosAsignacion['jefes_elegibles'],
        ]);
    }

    public function store(GuardarTallerRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $taller = $this->catalogoService->crear(
            (string) $datos['codigo'],
            (string) $datos['nombre'],
        );

        return back()->with('exito', "Taller '{$taller->nombre}' ({$taller->codigo}) incorporado al catálogo.");
    }

    public function update(GuardarTallerRequest $request, Taller $taller): RedirectResponse
    {
        $datos = $request->validated();

        $actualizado = $this->catalogoService->actualizar(
            $taller,
            (string) $datos['codigo'],
            (string) $datos['nombre'],
            (bool) ($datos['activo'] ?? $taller->activo),
        );

        return back()->with('exito', "Taller '{$actualizado->nombre}' actualizado conservando su historial.");
    }

    public function cambiarEstado(CambiarEstadoTallerRequest $request, Taller $taller): RedirectResponse
    {
        $activo = (bool) $request->validated('activo');
        $this->catalogoService->cambiarEstado($taller, $activo);

        $accion = $activo ? 'activado' : 'desactivado';

        return back()->with('exito', "Taller '{$taller->nombre}' {$accion} sin alterar su historial.");
    }
}

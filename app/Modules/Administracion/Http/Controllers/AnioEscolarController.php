<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\ActivarAnioEscolarRequest;
use App\Modules\Administracion\Http\Requests\CerrarAnioEscolarRequest;
use App\Modules\Administracion\Http\Requests\PlanificarAnioEscolarRequest;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Services\CicloAnioEscolarService;
use App\Modules\Administracion\Services\EstructuraAcademicaService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class AnioEscolarController extends Controller
{
    public function __construct(
        private readonly CicloAnioEscolarService $cicloAnioService,
        private readonly EstructuraAcademicaService $estructuraService,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', AnioEscolar::class);

        $anios = $this->cicloAnioService->listarConResumen();
        $anioConsultaId = (int) ($request->query('anio_id') ?: $request->session()->get('anio_escolar_id', 0));

        $anioSeleccionado = collect($anios)->firstWhere('id', $anioConsultaId)
            ?? collect($anios)->firstWhere('estado', 'activo')
            ?? ($anios[0] ?? null);

        $estructura = $this->estructuraService->obtenerEstructura((int) ($anioSeleccionado['id'] ?? 0));

        return Inertia::render('Administracion/Estructura/Index', [
            'moduloActual' => 'administracion',
            'seccionActiva' => 'estructura',
            'aniosEscolares' => $anios,
            'anioEstructura' => $anioSeleccionado,
            'grados' => $estructura['grados'],
            'secciones' => $estructura['secciones'],
        ]);
    }

    public function store(PlanificarAnioEscolarRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $nuevo = $this->cicloAnioService->planificar(
            (int) $datos['anio'],
            $datos['fecha_apertura'] ?? null,
            (bool) ($datos['generar_secciones_base'] ?? true),
        );

        return back()->with('exito', "Año escolar {$nuevo->anio} registrado en estado planificado.");
    }

    public function activar(ActivarAnioEscolarRequest $request, AnioEscolar $anioEscolar): RedirectResponse
    {
        $activado = $this->cicloAnioService->activar(
            $anioEscolar,
            $request->validated('fecha_apertura'),
        );

        $request->session()->put('anio_escolar_id', (int) $activado->id);

        return back()->with('exito', "Año escolar {$activado->anio} activado como periodo vigente de la institución.");
    }

    public function cerrar(CerrarAnioEscolarRequest $request, AnioEscolar $anioEscolar): RedirectResponse
    {
        $datos = $request->validated();

        $cerrado = $this->cicloAnioService->cerrar(
            $anioEscolar,
            $datos['fecha_cierre'] ?? null,
            $datos['motivo'] ?? null,
        );

        return back()->with('exito', "Año escolar {$cerrado->anio} cerrado definitivamente. Los módulos anuales pasan a modo solo lectura.");
    }
}

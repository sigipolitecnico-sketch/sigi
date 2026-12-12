<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\AccesoTalleresService;
use App\Modules\GestionTalleres\Services\DirectorioTalleresService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class TalleresPanelController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly DirectorioTalleresService $directorio,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', InscripcionTaller::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();

        $resumen = $this->directorio->resumenDelAnio($usuario, $anioId);
        $buscadorEstudiantes = $this->directorio->directorioBuscadorHistorial($usuario, $anioId);

        return Inertia::render('GestionTalleres/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleres' => $resumen['talleres'],
            'metricas' => $resumen['metricas'],
            'buscadorEstudiantes' => $buscadorEstudiantes,
        ]);
    }

    public function listado(Request $request): Response
    {
        Gate::authorize('viewAny', InscripcionTaller::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();

        $resumen = $this->directorio->resumenDelAnio($usuario, $anioId);

        return Inertia::render('GestionTalleres/Listado/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleres' => $resumen['talleres'],
            'metricas' => $resumen['metricas'],
        ]);
    }

    public function show(Request $request, int $taller): Response
    {
        Gate::authorize('viewAny', InscripcionTaller::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();

        abort_unless($this->accesoTalleres->puedeAccederATaller($usuario, $taller, $anioId), 403);

        $filtros = [
            'buscar' => (string) $request->query('buscar', ''),
            'grado_id' => (string) $request->query('grado_id', ''),
            'seccion_id' => (string) $request->query('seccion_id', ''),
            'estado_pago' => (string) $request->query('estado_pago', 'todos'),
        ];

        $detalle = $this->directorio->detalleTaller($taller, $anioId, $filtros);
        $secciones = $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [];
        $talleresVisibles = $this->accesoTalleres->talleresVisibles($usuario, $anioId);
        $talleresDestino = $usuario->can('talleres.cambiar_taller')
            ? $this->talleresCatalogo->talleresActivos()
            : [];

        return Inertia::render('GestionTalleres/Taller/Show', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'taller' => $detalle['taller'],
            'talleresVisibles' => $talleresVisibles,
            'talleresActivos' => $talleresDestino,
            'grados' => $detalle['grados'],
            'secciones' => $secciones,
            'modulosFormativos' => $detalle['modulos_formativos'],
            'conceptos' => $detalle['conceptos'],
            'inscripciones' => $detalle['inscripciones'],
            'metricas' => $detalle['metricas'],
            'filtros' => $filtros,
            'alumnosPorSeccion' => (object) ($this->directorio->alumnosPorTallerYSeccion($anioId, [$taller])[$taller] ?? []),
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function modoLote(Request $request, int $taller): Response
    {
        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();

        Gate::authorize('registrarEnTaller', [PagoEstudiante::class, $taller, $anioId]);

        $detalle = $this->directorio->detalleTaller($taller, $anioId);
        $talleresVisibles = $this->accesoTalleres->talleresVisibles($usuario, $anioId);
        $secciones = $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [];

        return Inertia::render('GestionTalleres/ModoLote/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'taller' => $detalle['taller'],
            'talleresVisibles' => $talleresVisibles,
            'grados' => $detalle['grados'],
            'secciones' => $secciones,
            'conceptos' => $detalle['conceptos'],
            'inscripciones' => $detalle['inscripciones'],
            'alumnosPorSeccion' => (object) ($this->directorio->alumnosPorTallerYSeccion($anioId, [$taller])[$taller] ?? []),
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function configuracion(Request $request): RedirectResponse
    {
        Gate::authorize('viewAny', InscripcionTaller::class);

        if ($request->user()?->can('talleres.conceptos.gestionar') === true) {
            return redirect()->route('talleres.conceptos.index', $request->query());
        }

        if ($request->user()?->can('talleres.modulo_formativo.gestionar') === true) {
            return redirect()->route('talleres.modulos.index', $request->query());
        }

        return redirect()->route('talleres.index');
    }

    /**
     * @return array{id:int, anio:int, estado:string}
     */
    private function resolverAnioContexto(Request $request): array
    {
        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);

        return ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
    }
}

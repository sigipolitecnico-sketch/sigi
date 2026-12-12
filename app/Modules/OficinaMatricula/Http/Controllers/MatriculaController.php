<?php

namespace App\Modules\OficinaMatricula\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Http\Requests\ActualizarMatriculaRequest;
use App\Modules\OficinaMatricula\Http\Requests\RegistrarMatriculaRequest;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Services\DirectorioMatriculaService;
use App\Modules\OficinaMatricula\Services\MatricularEstudianteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class MatriculaController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly DirectorioMatriculaService $directorio,
        private readonly MatricularEstudianteService $matricularEstudiante,
    ) {}

    public function portada(Request $request): Response|RedirectResponse
    {
        if (! Gate::allows('viewAny', Matricula::class) && Gate::allows('viewAny', DerivacionDocumento::class)) {
            return redirect()->route('oficina.derivaciones.index');
        }

        Gate::authorize('viewAny', Matricula::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);

        return Inertia::render('OficinaMatricula/Index', [
            'moduloActual' => 'oficina',
            'anioSeleccionado' => $anio,
            'metricas' => $this->directorio->metricasDelAnio($anioId),
        ]);
    }

    public function index(Request $request): Response|RedirectResponse
    {
        if (! Gate::allows('viewAny', Matricula::class) && Gate::allows('viewAny', DerivacionDocumento::class)) {
            return redirect()->route('oficina.derivaciones.index');
        }

        Gate::authorize('viewAny', Matricula::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        $secciones = $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [];

        $filtros = [
            'buscar' => (string) $request->query('buscar', ''),
            'grado_id' => (string) $request->query('grado_id', ''),
            'seccion_id' => (string) $request->query('seccion_id', ''),
            'estado' => (string) $request->query('estado', 'matriculado'),
            'tipo' => (string) $request->query('tipo', 'todos'),
        ];

        return Inertia::render('OficinaMatricula/Matriculas/Index', [
            'moduloActual' => 'oficina',
            'anioSeleccionado' => $anio,
            'grados' => $this->extraerGrados($secciones),
            'secciones' => $secciones,
            'filtros' => $filtros,
            'metricas' => $this->directorio->metricasDelAnio($anioId),
            'matriculas' => $this->directorio->listarMatriculas($anioId, $filtros),
        ]);
    }

    public function sugerencias(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Matricula::class);

        $buscar = trim((string) $request->query('q', ''));
        if ($buscar === '') {
            return response()->json(['sugerencias' => []]);
        }

        $anioId = (int) ($this->resolverAnioContexto($request)['id'] ?? 0);
        $paginado = $this->directorio->listarMatriculas($anioId, [
            'buscar' => $buscar,
            'grado_id' => (string) $request->query('grado_id', ''),
            'seccion_id' => (string) $request->query('seccion_id', ''),
            'estado' => (string) $request->query('estado', 'matriculado'),
            'tipo' => (string) $request->query('tipo', 'todos'),
        ], 10);

        return response()->json([
            'sugerencias' => array_values($paginado->items()),
        ]);
    }

    public function create(Request $request): Response
    {
        Gate::authorize('create', Matricula::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        $secciones = $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [];

        return Inertia::render('OficinaMatricula/Matriculas/Crear', [
            'moduloActual' => 'oficina',
            'anioSeleccionado' => $anio,
            'grados' => $this->extraerGrados($secciones),
            'secciones' => $secciones,
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function store(RegistrarMatriculaRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        // Autollenado: si la ficha ya existe en SIGI se actualiza la misma (nunca se duplica).
        $existente = ! empty($datos['estudiante_id']) ? Estudiante::query()->findOrFail((int) $datos['estudiante_id']) : null;
        $matricula = $this->matricularEstudiante->matricular($datos, $existente);
        $nombre = $matricula->estudiante?->nombreCompleto() ?? 'Estudiante';

        return redirect()
            ->route('oficina.index')
            ->with('exito', "Matrícula de {$nombre} registrada correctamente.");
    }

    public function update(ActualizarMatriculaRequest $request, Matricula $matricula): RedirectResponse
    {
        $actualizada = $this->matricularEstudiante->actualizar($matricula, $request->validated());
        $nombre = $actualizada->estudiante?->nombreCompleto() ?? 'Estudiante';

        return redirect()
            ->back()
            ->with('exito', "Matrícula de {$nombre} actualizada correctamente.");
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

    /**
     * @param  list<array{id:int, grado_id:int, grado_numero:int, grado:string, letra:string}>  $secciones
     * @return list<array{id:int, numero:int, nombre:string}>
     */
    private function extraerGrados(array $secciones): array
    {
        return collect($secciones)
            ->unique('grado_id')
            ->map(fn (array $s) => [
                'id' => (int) $s['grado_id'],
                'numero' => (int) $s['grado_numero'],
                'nombre' => (string) $s['grado'],
            ])
            ->values()
            ->all();
    }
}

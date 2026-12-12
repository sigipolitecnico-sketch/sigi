<?php

namespace App\Modules\OficinaMatricula\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Http\Requests\GuardarEstudianteRequest;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Reports\FichaPadronEstudianteReport;
use App\Modules\OficinaMatricula\Services\DirectorioMatriculaService;
use App\Modules\OficinaMatricula\Services\GuardarApoderadoService;
use App\Modules\OficinaMatricula\Services\GuardarEstudianteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class EstudianteController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly DirectorioMatriculaService $directorio,
        private readonly GuardarEstudianteService $guardarEstudiante,
        private readonly GuardarApoderadoService $guardarApoderado,
        private readonly FichaPadronEstudianteReport $reporteFicha,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Estudiante::class);

        $anioId = $this->resolverAnioContextoId($request);
        $filtros = [
            'buscar' => (string) $request->query('buscar', ''),
            'estado' => (string) $request->query('estado', 'todos'),
        ];

        return Inertia::render('OficinaMatricula/Estudiantes/Index', [
            'moduloActual' => 'oficina',
            'filtros' => $filtros,
            'estudiantes' => $this->directorio->listarEstudiantesPadron($filtros, $anioId),
        ]);
    }

    public function sugerencias(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Estudiante::class);

        $buscar = trim((string) $request->query('q', ''));
        if ($buscar === '') {
            return response()->json(['sugerencias' => []]);
        }

        $anioId = $this->resolverAnioContextoId($request);
        $paginado = $this->directorio->listarEstudiantesPadron([
            'buscar' => $buscar,
            'estado' => (string) $request->query('estado', 'todos'),
        ], $anioId, 10);

        return response()->json([
            'sugerencias' => array_values($paginado->items()),
        ]);
    }

    public function edit(Request $request, Estudiante $estudiante): Response
    {
        Gate::authorize('view', $estudiante);

        $anioId = $this->resolverAnioContextoId($request);

        return Inertia::render('OficinaMatricula/Estudiantes/Editar', [
            'moduloActual' => 'oficina',
            'ficha' => $this->directorio->fichaCompleta($estudiante, $anioId),
        ]);
    }

    public function update(GuardarEstudianteRequest $request, Estudiante $estudiante): RedirectResponse
    {
        $actualizado = $this->guardarEstudiante->actualizar($estudiante, $request->validated());

        return redirect()
            ->back()
            ->with('exito', "Ficha única de {$actualizado->nombreCompleto()} actualizada correctamente.");
    }

    public function descargarFichaPdf(Request $request, Estudiante $estudiante): SymfonyResponse
    {
        Gate::authorize('descargarFicha', Estudiante::class);

        $anioId = $this->resolverAnioContextoId($request);
        $ficha = $this->directorio->fichaCompleta($estudiante, $anioId);

        return $this->reporteFicha->descargarIndividual($ficha);
    }

    public function buscarApoderados(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Apoderado::class);

        $termino = trim((string) $request->query('q', ''));

        return response()->json([
            'apoderados' => $this->guardarApoderado->buscar($termino),
        ]);
    }

    private function resolverAnioContextoId(Request $request): int
    {
        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anio = ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();

        return (int) ($anio['id'] ?? 0);
    }
}

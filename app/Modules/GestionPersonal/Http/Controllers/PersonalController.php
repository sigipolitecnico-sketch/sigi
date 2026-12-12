<?php

namespace App\Modules\GestionPersonal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GestionPersonal\Http\Requests\GuardarPersonalRequest;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Services\DirectorioPersonalService;
use App\Modules\GestionPersonal\Services\GuardarPersonalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class PersonalController extends Controller
{
    public function __construct(
        private readonly DirectorioPersonalService $directorio,
        private readonly GuardarPersonalService $guardarPersonal,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Personal::class);

        $filtros = [
            'buscar' => (string) $request->query('buscar', ''),
            'estado' => (string) $request->query('estado', 'todos'),
            'condicion' => (string) $request->query('condicion', 'todas'),
        ];

        $paginado = $this->directorio->listar($filtros)->through(
            fn (Personal $p) => $this->transformarFila($p),
        );

        return Inertia::render('GestionPersonal/Index', [
            'moduloActual' => 'personal',
            'filtros' => $filtros,
            'metricas' => $this->directorio->metricas(),
            'personal' => $paginado,
        ]);
    }

    public function sugerencias(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Personal::class);

        $buscar = trim((string) $request->query('q', ''));
        if ($buscar === '') {
            return response()->json(['sugerencias' => []]);
        }

        $items = collect($this->directorio->listar([
            'buscar' => $buscar,
            'estado' => (string) $request->query('estado', 'todos'),
            'condicion' => (string) $request->query('condicion', 'todas'),
        ], 10)->items())->map(fn (Personal $p) => $this->transformarFila($p))->values()->all();

        return response()->json(['sugerencias' => $items]);
    }

    public function create(): Response
    {
        Gate::authorize('create', Personal::class);

        return Inertia::render('GestionPersonal/Formulario', [
            'moduloActual' => 'personal',
            'modo' => 'crear',
            'ficha' => null,
        ]);
    }

    public function store(GuardarPersonalRequest $request): RedirectResponse
    {
        $personal = $this->guardarPersonal->crear($request->validated());

        return redirect()
            ->route('personal.index')
            ->with('exito', "Ficha de {$personal->nombreCompleto()} registrada correctamente.");
    }

    public function edit(Personal $personal): Response
    {
        Gate::authorize('update', $personal);

        $personal->load('areasCursosActivos');

        return Inertia::render('GestionPersonal/Formulario', [
            'moduloActual' => 'personal',
            'modo' => 'editar',
            'ficha' => $this->transformarFila($personal),
        ]);
    }

    public function update(GuardarPersonalRequest $request, Personal $personal): RedirectResponse
    {
        $actualizado = $this->guardarPersonal->actualizar($personal, $request->validated());

        return redirect()
            ->route('personal.index')
            ->with('exito', "Ficha de {$actualizado->nombreCompleto()} actualizada correctamente.");
    }

    /**
     * @return array<string, mixed>
     */
    private function transformarFila(Personal $personal): array
    {
        return [
            'id' => (int) $personal->id,
            'nombres' => $personal->nombres,
            'apellido_paterno' => $personal->apellido_paterno,
            'apellido_materno' => $personal->apellido_materno,
            'nombre_completo' => $personal->nombreCompleto(),
            'dni' => $personal->dni,
            'celular' => $personal->celular,
            'especialidad' => $personal->especialidad,
            'cargo' => $personal->cargo,
            'aulas_a_cargo' => $personal->aulas_a_cargo,
            'condicion_laboral' => $personal->condicion_laboral,
            'total_horas' => (int) $personal->total_horas,
            'fecha_ingreso' => $personal->fecha_ingreso?->toDateString(),
            'activo' => (bool) $personal->activo,
            'fecha_cese' => $personal->fecha_cese?->toDateString(),
            'motivo_inactivacion' => $personal->motivo_inactivacion,
            'areas_cursos' => $personal->areasCursosActivos
                ->map(fn ($area) => [
                    'id' => (int) $area->id,
                    'nombre' => (string) $area->nombre,
                    'horas' => (int) $area->horas,
                ])
                ->values()
                ->all(),
        ];
    }
}

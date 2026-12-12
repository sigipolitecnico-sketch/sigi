<?php

namespace App\Modules\Administracion\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Http\Requests\CrearUsuarioRequest;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\CrearUsuarioService;
use App\Modules\Administracion\Services\DirectorioUsuariosService;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

final class UsuarioController extends Controller
{
    public function __construct(
        private readonly DirectorioUsuariosService $directorioService,
        private readonly CrearUsuarioService $crearUsuarioService,
    ) {}

    public function portada(): Response
    {
        Gate::authorize('viewAny', Usuario::class);

        $metricasUsuarios = $this->directorioService->metricas();
        $anioActivo = AnioEscolar::query()->where('estado', 'activo')->value('anio');
        $talleresActivos = Taller::query()->where('activo', true)->count();

        return Inertia::render('Administracion/Index', [
            'moduloActual' => 'administracion',
            'resumen' => [
                'usuarios_activos' => $metricasUsuarios['activos'] ?? 0,
                'anio_activo' => $anioActivo !== null ? (int) $anioActivo : null,
                'talleres_activos' => $talleresActivos,
            ],
        ]);
    }

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', Usuario::class);

        $filtros = [
            'buscar' => (string) $request->query('buscar', ''),
            'estado' => (string) $request->query('estado', 'todos'),
            'rol' => (string) $request->query('rol', 'todos'),
        ];

        return Inertia::render('Administracion/Usuarios/Index', [
            'moduloActual' => 'administracion',
            'seccionActiva' => 'usuarios',
            'filtros' => $filtros,
            'metricas' => $this->directorioService->metricas(),
            'usuarios' => $this->directorioService->listar($filtros),
            'catalogoRoles' => collect(Permisos::ROLES)
                ->map(fn (string $nombre, string $codigo) => ['codigo' => $codigo, 'nombre' => $nombre])
                ->values()
                ->all(),
        ]);
    }

    public function sugerencias(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', Usuario::class);

        $buscar = trim((string) $request->query('q', ''));
        if ($buscar === '') {
            return response()->json(['sugerencias' => []]);
        }

        $paginado = $this->directorioService->listar([
            'buscar' => $buscar,
            'estado' => (string) $request->query('estado', 'todos'),
            'rol' => (string) $request->query('rol', 'todos'),
        ], 10);

        return response()->json([
            'sugerencias' => array_values($paginado->items()),
        ]);
    }

    public function store(CrearUsuarioRequest $request): RedirectResponse
    {
        $datos = $request->validated();

        $creado = $this->crearUsuarioService->ejecutar([
            'nombre_encargado' => (string) $datos['nombre_encargado'],
            'usuario' => (string) $datos['usuario'],
            'password' => (string) $datos['password'],
            'roles' => array_values($datos['roles']),
        ]);

        return back()->with('exito', "Cuenta '{$creado->usuario}' creada correctamente.");
    }
}

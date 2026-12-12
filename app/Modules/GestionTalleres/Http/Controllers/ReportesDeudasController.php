<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Exports\DeudoresTalleresExport;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Reports\DeudoresTalleresReport;
use App\Modules\GestionTalleres\Reports\FichaDeudasEstudianteReport;
use App\Modules\GestionTalleres\Services\AccesoTalleresService;
use App\Modules\GestionTalleres\Services\DirectorioTalleresService;
use App\Modules\GestionTalleres\Services\ReportesDeudasTalleresService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

final class ReportesDeudasController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly DirectorioTalleresService $directorio,
        private readonly ReportesDeudasTalleresService $reportesService,
        private readonly DeudoresTalleresReport $deudoresPdfReport,
        private readonly FichaDeudasEstudianteReport $fichaEstudianteReport,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        Gate::authorize('verDeudores', InscripcionTaller::class);

        $anio = $this->resolverAnio($request);
        $anioId = (int) ($anio['id'] ?? 0);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();

        $filtros = [
            'buscar' => (string) $request->query('buscar', ''),
            'taller_id' => (string) $request->query('taller_id', ''),
            'grado_id' => (string) $request->query('grado_id', ''),
            'seccion_id' => (string) $request->query('seccion_id', ''),
        ];

        $reporte = $this->reportesService->listaDeudores($usuario, $anioId, $filtros);
        $talleresVisibles = $this->accesoTalleres->talleresVisibles($usuario, $anioId);

        return Inertia::render('GestionTalleres/Deudores/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresVisibles' => $talleresVisibles,
            // taller_id => [seccion_id => alumnos]: los filtros solo ofrecen grados/secciones con alumnos.
            'alumnosPorTallerSeccion' => (object) $this->directorio->alumnosPorTallerYSeccion(
                $anioId,
                array_map(fn (array $t) => (int) $t['id'], $talleresVisibles),
            ),
            'grados' => $this->anioEscolarService->gradosActivos(),
            'secciones' => $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [],
            'filtros' => $filtros,
            'totales' => $reporte['totales'],
            'deudores' => $reporte['deudores'],
        ]);
    }

    public function exportarExcel(Request $request): Response
    {
        Gate::authorize('exportarDeudores', InscripcionTaller::class);

        $anio = $this->resolverAnio($request);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();
        $reporte = $this->reportesService->listaDeudores($usuario, (int) $anio['id'], $request->query());

        $nombre = sprintf('deudores_talleres_%s.xlsx', $anio['anio']);

        return Excel::download(new DeudoresTalleresExport($reporte), $nombre);
    }

    public function exportarPdf(Request $request): Response
    {
        Gate::authorize('exportarDeudores', InscripcionTaller::class);

        $anio = $this->resolverAnio($request);
        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();
        $reporte = $this->reportesService->listaDeudores($usuario, (int) $anio['id'], $request->query());

        $nombre = sprintf('deudores_talleres_%s.pdf', $anio['anio']);

        return $this->deudoresPdfReport->descargar($reporte, $nombre);
    }

    public function fichaEstudianteShow(Request $request, int $estudiante): InertiaResponse
    {
        Gate::authorize('fichaDeudas', InscripcionTaller::class);

        $anio = $this->resolverAnio($request);
        $ficha = $this->reportesService->fichaHistoricaEstudiante($estudiante);

        return Inertia::render('GestionTalleres/Estudiantes/Historial', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'ficha' => $ficha,
            'grados' => $this->anioEscolarService->gradosActivos(),
            'talleresActivos' => $this->talleresCatalogo->talleresActivos(),
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function fichaEstudiantePdf(int $estudiante): Response
    {
        Gate::authorize('fichaDeudas', InscripcionTaller::class);

        $ficha = $this->reportesService->fichaHistoricaEstudiante($estudiante);
        $slug = Str::slug((string) ($ficha['estudiante']['nombre_completo'] ?? "estudiante_{$estudiante}"), '_');
        $nombre = "ficha_deudas_{$slug}.pdf";

        return $this->fichaEstudianteReport->descargar($ficha, $nombre);
    }

    /**
     * @return array{id:int, anio:int, estado:string}
     */
    private function resolverAnio(Request $request): array
    {
        $desdeQuery = $request->query('anio_escolar_id');
        if (is_numeric($desdeQuery) && (int) $desdeQuery > 0) {
            $encontrado = $this->anioEscolarService->obtener((int) $desdeQuery);
            if ($encontrado !== null) {
                return $encontrado;
            }
        }

        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);

        return ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
    }
}

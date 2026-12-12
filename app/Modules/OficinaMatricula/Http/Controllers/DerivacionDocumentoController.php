<?php

namespace App\Modules\OficinaMatricula\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\OficinaMatricula\Exports\DerivacionesExport;
use App\Modules\OficinaMatricula\Http\Requests\AnularDerivacionDocumentoRequest;
use App\Modules\OficinaMatricula\Http\Requests\GuardarDerivacionDocumentoRequest;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Reports\DerivacionesReport;
use App\Modules\OficinaMatricula\Services\DerivacionDocumentosService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class DerivacionDocumentoController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly PersonalLookupService $personalLookup,
        private readonly DerivacionDocumentosService $derivaciones,
        private readonly DerivacionesReport $reportePdf,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('viewAny', DerivacionDocumento::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        $filtros = $this->extraerFiltros($request);

        return Inertia::render('OficinaMatricula/Derivaciones/Index', [
            'moduloActual' => 'oficina',
            'anioSeleccionado' => $anio,
            'filtros' => $filtros,
            'metricas' => $this->derivaciones->metricasDelAnio($anioId),
            'derivaciones' => $this->derivaciones->listar($anioId, $filtros),
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function buscarPersonal(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DerivacionDocumento::class);

        $termino = trim((string) $request->query('q', ''));

        return response()->json([
            'personal' => $termino === '' ? [] : $this->personalLookup->buscar($termino, true),
        ]);
    }

    public function sugerencias(Request $request): JsonResponse
    {
        Gate::authorize('viewAny', DerivacionDocumento::class);

        $buscar = trim((string) $request->query('q', ''));
        if ($buscar === '') {
            return response()->json(['sugerencias' => []]);
        }

        $anioId = (int) ($this->resolverAnioContexto($request)['id'] ?? 0);
        $filtros = $this->extraerFiltros($request);
        $filtros['buscar'] = $buscar;
        $paginado = $this->derivaciones->listar($anioId, $filtros, 10);

        return response()->json([
            'sugerencias' => array_values($paginado->items()),
        ]);
    }

    public function exportarExcel(Request $request): BinaryFileResponse
    {
        Gate::authorize('exportar', DerivacionDocumento::class);

        $reporte = $this->construirReporte($request);
        $sufijo = $this->construirSufijoArchivo($reporte);

        return Excel::download(new DerivacionesExport($reporte), "derivacion_documentos_{$sufijo}.xlsx");
    }

    public function exportarPdf(Request $request): SymfonyResponse
    {
        Gate::authorize('exportar', DerivacionDocumento::class);

        $reporte = $this->construirReporte($request);
        $sufijo = $this->construirSufijoArchivo($reporte);

        return $this->reportePdf->descargar($reporte, "derivacion_documentos_{$sufijo}.pdf");
    }

    public function store(GuardarDerivacionDocumentoRequest $request): RedirectResponse
    {
        $derivacion = $this->derivaciones->registrar($request->validated());
        $correlativo = str_pad((string) $derivacion->numero, 4, '0', STR_PAD_LEFT);

        return redirect()
            ->route('oficina.derivaciones.index')
            ->with('exito', "Derivación N.º {$correlativo} registrada correctamente.");
    }

    public function update(GuardarDerivacionDocumentoRequest $request, DerivacionDocumento $derivacion): RedirectResponse
    {
        $actualizada = $this->derivaciones->actualizar($derivacion, $request->validated());
        $correlativo = str_pad((string) $actualizada->numero, 4, '0', STR_PAD_LEFT);

        return redirect()
            ->back()
            ->with('exito', "Derivación N.º {$correlativo} actualizada correctamente.");
    }

    public function anular(AnularDerivacionDocumentoRequest $request, DerivacionDocumento $derivacion): RedirectResponse
    {
        $usuarioId = (int) ($request->user()?->getAuthIdentifier() ?? 0);
        $anulada = $this->derivaciones->anular(
            derivacion: $derivacion,
            motivo: (string) $request->validated('motivo'),
            usuarioId: $usuarioId,
        );
        $correlativo = str_pad((string) $anulada->numero, 4, '0', STR_PAD_LEFT);

        return redirect()
            ->back()
            ->with('exito', "Derivación N.º {$correlativo} anulada dejando constancia en auditoría.");
    }

    /**
     * @return array{buscar:string, estado:string, fecha_desde:string, fecha_hasta:string}
     */
    private function extraerFiltros(Request $request): array
    {
        return [
            'buscar' => (string) $request->query('buscar', ''),
            'estado' => (string) $request->query('estado', 'vigentes'),
            'fecha_desde' => (string) $request->query('fecha_desde', ''),
            'fecha_hasta' => (string) $request->query('fecha_hasta', ''),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function construirReporte(Request $request): array
    {
        $anioQuery = $request->query('anio_escolar_id');
        $anio = is_numeric($anioQuery) && (int) $anioQuery > 0
            ? ($this->anioEscolarService->obtener((int) $anioQuery) ?? $this->resolverAnioContexto($request))
            : $this->resolverAnioContexto($request);

        return $this->derivaciones->paraExportar((int) ($anio['id'] ?? 0), $this->extraerFiltros($request));
    }

    /**
     * @param  array<string, mixed>  $reporte
     */
    private function construirSufijoArchivo(array $reporte): string
    {
        $anio = $reporte['anio']['anio'] ?? date('Y');
        $estado = Str::slug((string) ($reporte['estado_filtro'] ?? 'vigentes'), '_');

        return "{$anio}_{$estado}";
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

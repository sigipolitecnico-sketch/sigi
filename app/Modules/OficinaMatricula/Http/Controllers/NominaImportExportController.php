<?php

namespace App\Modules\OficinaMatricula\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Exports\NominaMatriculaExport;
use App\Modules\OficinaMatricula\Exports\PlantillaNominaSiagieExport;
use App\Modules\OficinaMatricula\Http\Requests\ConfirmarNominaSiagieRequest;
use App\Modules\OficinaMatricula\Http\Requests\PrevisualizarNominaSiagieRequest;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Reports\NominaMatriculaReport;
use App\Modules\OficinaMatricula\Services\DirectorioMatriculaService;
use App\Modules\OficinaMatricula\Services\ImportarNominaSiagieService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;

final class NominaImportExportController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly DirectorioMatriculaService $directorio,
        private readonly ImportarNominaSiagieService $importador,
        private readonly NominaMatriculaReport $reportePdf,
    ) {}

    public function importarIndex(Request $request): Response
    {
        Gate::authorize('importar', Matricula::class);

        $anio = $this->resolverAnioContexto($request);
        $anioId = (int) ($anio['id'] ?? 0);
        $loteId = $request->query('lote');

        return Inertia::render('OficinaMatricula/Nominas/Importar', [
            'moduloActual' => 'oficina',
            'anioSeleccionado' => $anio,
            'secciones' => $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [],
            'previsualizacion' => is_string($loteId) ? $this->importador->obtenerPrevisualizacion($loteId) : null,
        ]);
    }

    public function plantilla(): BinaryFileResponse
    {
        Gate::authorize('importar', Matricula::class);

        return Excel::download(new PlantillaNominaSiagieExport, 'plantilla_nomina_siagie_sigi.xlsx');
    }

    public function previsualizar(PrevisualizarNominaSiagieRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $anio = isset($datos['anio_escolar_id'])
            ? ($this->anioEscolarService->obtener((int) $datos['anio_escolar_id']) ?? $this->resolverAnioContexto($request))
            : $this->resolverAnioContexto($request);

        $anioId = (int) ($anio['id'] ?? 0);
        $seccionDefectoId = isset($datos['seccion_defecto_id']) ? (int) $datos['seccion_defecto_id'] : null;

        $resumen = $this->importador->previsualizar($request->file('archivo'), $anioId, $seccionDefectoId);

        return redirect()->route('oficina.nominas.importar.index', [
            'lote' => $resumen['lote_id'],
        ]);
    }

    public function confirmar(ConfirmarNominaSiagieRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $resultado = $this->importador->confirmar(
            loteId: (string) $datos['lote_id'],
            omitirErrores: (bool) ($datos['omitir_errores'] ?? false),
        );

        $partes = [
            "{$resultado['matriculados']} matrícula(s) registrada(s)",
            "{$resultado['fichas_actualizadas']} ficha(s) actualizada(s)",
        ];
        if (($resultado['secciones_reubicadas'] ?? 0) > 0) {
            $partes[] = "{$resultado['secciones_reubicadas']} cambio(s) de sección aplicado(s)";
        }
        if ($resultado['omitidos'] > 0) {
            $partes[] = "{$resultado['omitidos']} fila(s) omitida(s)";
        }
        $mensaje = 'Importación completada: '.implode(', ', $partes).'.';

        return redirect()
            ->route('oficina.index')
            ->with('exito', $mensaje);
    }

    public function exportarExcel(Request $request): BinaryFileResponse
    {
        Gate::authorize('exportar', Matricula::class);

        $nomina = $this->construirNomina($request);
        $sufijo = $this->construirSufijoArchivo($nomina);

        return Excel::download(new NominaMatriculaExport($nomina), "nomina_matricula_{$sufijo}.xlsx");
    }

    public function exportarPdf(Request $request): SymfonyResponse
    {
        Gate::authorize('exportar', Matricula::class);

        $nomina = $this->construirNomina($request);
        $sufijo = $this->construirSufijoArchivo($nomina);

        return $this->reportePdf->descargar($nomina, "nomina_matricula_{$sufijo}.pdf");
    }

    /**
     * @return array<string, mixed>
     */
    private function construirNomina(Request $request): array
    {
        $anioQuery = $request->query('anio_escolar_id');
        $anio = is_numeric($anioQuery) && (int) $anioQuery > 0
            ? ($this->anioEscolarService->obtener((int) $anioQuery) ?? $this->resolverAnioContexto($request))
            : $this->resolverAnioContexto($request);

        $gradoId = is_numeric($request->query('grado_id')) ? (int) $request->query('grado_id') : null;
        $seccionId = is_numeric($request->query('seccion_id')) ? (int) $request->query('seccion_id') : null;
        $incluirSalidas = filter_var($request->query('incluir_salidas', false), FILTER_VALIDATE_BOOLEAN);
        $estado = is_string($request->query('estado')) ? $request->query('estado') : null;
        $tipo = is_string($request->query('tipo')) ? $request->query('tipo') : null;

        return $this->directorio->nominaParaExportar(
            anioEscolarId: (int) ($anio['id'] ?? 0),
            gradoId: $gradoId,
            seccionId: $seccionId,
            incluirSalidas: $incluirSalidas,
            estado: $estado,
            tipo: $tipo,
        );
    }

    /**
     * @param  array<string, mixed>  $nomina
     */
    private function construirSufijoArchivo(array $nomina): string
    {
        $anio = $nomina['anio']['anio'] ?? date('Y');
        $partes = [
            (string) $anio,
            Str::slug((string) ($nomina['alcance_etiqueta'] ?? $nomina['filtro_etiqueta'] ?? 'general'), '_'),
        ];

        $estado = (string) ($nomina['estado_filtro'] ?? 'matriculado');
        if ($estado !== 'matriculado') {
            $partes[] = Str::slug($estado, '_');
        }

        $tipo = (string) ($nomina['tipo_filtro'] ?? 'todos');
        if ($tipo !== 'todos') {
            $partes[] = Str::slug($tipo, '_');
        }

        return implode('_', array_filter($partes));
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

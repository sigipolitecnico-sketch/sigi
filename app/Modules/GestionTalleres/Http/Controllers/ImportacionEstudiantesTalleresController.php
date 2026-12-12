<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Exports\PlantillaImportacionTalleresExport;
use App\Modules\GestionTalleres\Http\Requests\ConfirmarImportacionTalleresRequest;
use App\Modules\GestionTalleres\Http\Requests\PrevisualizarImportacionTalleresRequest;
use App\Modules\GestionTalleres\Services\ImportarEstudiantesTalleresService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

final class ImportacionEstudiantesTalleresController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly ImportarEstudiantesTalleresService $importador,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        abort_unless($request->user()?->can('talleres.asignar_taller') === true, 403);

        $anio = $this->resolverAnio($request);
        $anioId = (int) ($anio['id'] ?? 0);
        $loteId = $request->query('lote_id');

        return Inertia::render('GestionTalleres/Importar/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresActivos' => $this->talleresCatalogo->talleresActivos(),
            'secciones' => $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [],
            'previsualizacion' => is_string($loteId) ? $this->importador->obtenerPrevisualizacion($loteId) : null,
        ]);
    }

    public function plantilla(Request $request): Response
    {
        abort_unless($request->user()?->can('talleres.asignar_taller') === true, 403);

        return Excel::download(
            new PlantillaImportacionTalleresExport,
            'plantilla_estudiantes_talleres_sigi.xlsx',
        );
    }

    public function previsualizar(PrevisualizarImportacionTalleresRequest $request): RedirectResponse
    {
        $anio = $this->resolverAnio($request);
        $seccionDefecto = $request->validated('seccion_defecto_id');

        $resumen = $this->importador->previsualizar(
            archivo: $request->file('archivo'),
            anioEscolarId: (int) ($anio['id'] ?? 0),
            seccionDefectoId: $seccionDefecto !== null ? (int) $seccionDefecto : null,
        );

        return redirect()->route('talleres.importar.index', ['lote_id' => $resumen['lote_id']]);
    }

    public function confirmar(ConfirmarImportacionTalleresRequest $request): RedirectResponse
    {
        $resultado = $this->importador->confirmar(
            loteId: (string) $request->validated('lote_id'),
            usuarioId: (int) $request->user()->id,
            omitirErrores: (bool) $request->boolean('omitir_errores'),
        );

        $mensaje = sprintf(
            'Importación completada: %d asignado(s) a taller, %d cambio(s) de taller, %d salida(s) sincronizada(s) y %d matrícula(s) nueva(s) en Oficina.',
            $resultado['asignados_taller'],
            $resultado['cambios_taller'],
            $resultado['salidas_registradas'],
            $resultado['matriculados_oficina'],
        );

        return redirect()
            ->route('talleres.index')
            ->with('exito', $mensaje);
    }

    /**
     * @return array{id:int, anio:int, estado:string}
     */
    private function resolverAnio(Request $request): array
    {
        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);

        return ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
    }
}

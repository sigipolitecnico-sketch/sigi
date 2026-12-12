<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Exports\NominaEspecialidadExport;
use App\Modules\GestionTalleres\Http\Requests\GuardarModuloFormativoRequest;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Reports\NominaEspecialidadReport;
use App\Modules\GestionTalleres\Services\AccesoTalleresService;
use App\Modules\GestionTalleres\Services\ModulosFormativosService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response as InertiaResponse;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\Response;

final class ModuloFormativoController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly ModulosFormativosService $modulosService,
        private readonly NominaEspecialidadReport $nominaPdfReport,
    ) {}

    public function index(Request $request): InertiaResponse
    {
        abort_unless($request->user()?->can('talleres.modulo_formativo.gestionar') === true, 403);

        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anio = ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
        $anioId = (int) ($anio['id'] ?? 0);

        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();
        $talleresVisibles = $this->accesoTalleres->talleresVisibles($usuario, $anioId);
        $tallerSolicitado = is_numeric($request->query('taller_id')) ? (int) $request->query('taller_id') : 0;

        $tallerActualId = 0;
        if ($tallerSolicitado > 0 && collect($talleresVisibles)->contains('id', $tallerSolicitado)) {
            $tallerActualId = $tallerSolicitado;
        } elseif ($talleresVisibles !== []) {
            $tallerActualId = (int) $talleresVisibles[0]['id'];
        }

        $tallerInfo = $tallerActualId > 0
            ? ($this->talleresCatalogo->talleresPorIds([$tallerActualId])[$tallerActualId] ?? null)
            : null;

        return Inertia::render('GestionTalleres/Modulos/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresVisibles' => $talleresVisibles,
            'taller' => $tallerInfo,
            'grados' => $this->anioEscolarService->gradosActivos(),
            'modulosFormativos' => $tallerActualId > 0
                ? $this->modulosService->listarPorTallerYAnio($tallerActualId, $anioId)
                : [],
        ]);
    }

    public function show(Request $request, ModuloFormativo $modulo): InertiaResponse
    {
        abort_unless($request->user()?->can('talleres.modulo_formativo.gestionar') === true, 403);

        $filtros = [
            'seccion_id' => (string) $request->query('seccion_id', ''),
            'buscar' => (string) $request->query('buscar', ''),
        ];

        $datos = $this->modulosService->construirNominaDeModulo($modulo, $filtros);

        return Inertia::render('GestionTalleres/Modulos/Show', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $datos['nomina_exportable']['anio'],
            'modulo' => $datos['modulo'],
            'seccionesGrado' => $datos['secciones_grado'],
            'estudiantes' => $datos['estudiantes'],
            'filtros' => $filtros,
        ]);
    }

    public function exportarExcel(Request $request, ModuloFormativo $modulo): Response
    {
        abort_unless(
            $request->user()?->can('talleres.modulo_formativo.gestionar') === true
            || $request->user()?->can('talleres.nomina.exportar') === true,
            403,
        );

        $datos = $this->modulosService->construirNominaDeModulo($modulo, $request->query());
        $slug = Str::slug($datos['modulo']['grado'].'_'.$datos['modulo']['taller_codigo'], '_');
        $anio = $datos['nomina_exportable']['anio']['anio'] ?? 'sigi';

        return Excel::download(
            new NominaEspecialidadExport($datos['nomina_exportable']),
            "nomina_modulo_{$slug}_{$anio}.xlsx",
        );
    }

    public function exportarPdf(Request $request, ModuloFormativo $modulo): Response
    {
        abort_unless(
            $request->user()?->can('talleres.modulo_formativo.gestionar') === true
            || $request->user()?->can('talleres.nomina.exportar') === true,
            403,
        );

        $datos = $this->modulosService->construirNominaDeModulo($modulo, $request->query());
        $slug = Str::slug($datos['modulo']['grado'].'_'.$datos['modulo']['taller_codigo'], '_');
        $anio = $datos['nomina_exportable']['anio']['anio'] ?? 'sigi';

        return $this->nominaPdfReport->descargar(
            $datos['nomina_exportable'],
            "nomina_modulo_{$slug}_{$anio}.pdf",
        );
    }

    public function store(GuardarModuloFormativoRequest $request): RedirectResponse
    {
        $modulo = $this->modulosService->crear($request->validated());

        return redirect()
            ->back()
            ->with('exito', "Módulo formativo «{$modulo->nombre}» registrado correctamente.");
    }

    public function update(GuardarModuloFormativoRequest $request, ModuloFormativo $modulo): RedirectResponse
    {
        $actualizado = $this->modulosService->actualizar($modulo, $request->validated());

        return redirect()
            ->back()
            ->with('exito', "Módulo formativo «{$actualizado->nombre}» actualizado correctamente.");
    }
}

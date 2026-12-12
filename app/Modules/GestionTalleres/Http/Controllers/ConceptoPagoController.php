<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Http\Requests\GuardarConceptoPagoRequest;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Services\AccesoTalleresService;
use App\Modules\GestionTalleres\Services\ConceptosPagoService;
use App\Modules\GestionTalleres\Services\DirectorioTalleresService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class ConceptoPagoController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly DirectorioTalleresService $directorio,
        private readonly ConceptosPagoService $conceptosService,
    ) {}

    public function index(Request $request): Response
    {
        abort_unless($request->user()?->can('talleres.conceptos.gestionar') === true, 403);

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

        $grados = $this->anioEscolarService->gradosActivos();
        $detalle = $tallerActualId > 0
            ? $this->directorio->detalleTaller($tallerActualId, $anioId)
            : ['taller' => null, 'conceptos' => []];

        return Inertia::render('GestionTalleres/Conceptos/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresVisibles' => $talleresVisibles,
            'taller' => $detalle['taller'],
            'grados' => $grados,
            'conceptos' => $detalle['conceptos'],
        ]);
    }

    public function store(GuardarConceptoPagoRequest $request): RedirectResponse
    {
        $concepto = $this->conceptosService->crear($request->validated());

        return redirect()
            ->back()
            ->with('exito', "Concepto de pago «{$concepto->nombre}» registrado correctamente.");
    }

    public function update(GuardarConceptoPagoRequest $request, ConceptoPago $concepto): RedirectResponse
    {
        $actualizado = $this->conceptosService->actualizar($concepto, $request->validated());

        return redirect()
            ->back()
            ->with('exito', "Concepto de pago «{$actualizado->nombre}» actualizado correctamente.");
    }
}

<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Http\Requests\ActualizarTallerSalidaRequest;
use App\Modules\GestionTalleres\Http\Requests\ReactivarEstudianteTallerRequest;
use App\Modules\GestionTalleres\Http\Requests\RegistrarSalidaTallerRequest;
use App\Modules\GestionTalleres\Services\TrasladadosRetiradosTallerService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class TrasladadosRetiradosController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly TrasladadosRetiradosTallerService $salidasService,
    ) {}

    public function index(Request $request): Response
    {
        $usuario = $request->user();
        abort_unless(
            $usuario !== null && ($usuario->can('talleres.asignar_taller') || $usuario->can('talleres.cambiar_taller')),
            403,
        );

        $anio = $this->resolverAnio($request);
        $anioId = (int) ($anio['id'] ?? 0);
        $datos = $this->salidasService->datosDelAnio($anioId);

        return Inertia::render('GestionTalleres/TrasladadosRetirados/Index', [
            'moduloActual' => 'talleres',
            'anioSeleccionado' => $anio,
            'talleresActivos' => $this->talleresCatalogo->talleresActivos(),
            'grados' => $this->anioEscolarService->gradosActivos(),
            'secciones' => $anioId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioId) : [],
            'salidas' => $datos['salidas'],
            'activosElegibles' => $datos['activos_elegibles'],
            'resumen' => $datos['resumen'],
            'fechaHoy' => now()->toDateString(),
        ]);
    }

    public function store(RegistrarSalidaTallerRequest $request): RedirectResponse
    {
        $anio = $this->resolverAnio($request);
        $this->salidasService->registrarSalida(
            anioEscolarId: (int) ($anio['id'] ?? 0),
            datos: $request->validated(),
            usuarioId: (int) $request->user()->id,
        );

        return redirect()
            ->back()
            ->with('exito', 'Situación de traslado o retiro registrada y sincronizada con Oficina y Matrícula.');
    }

    public function actualizarTaller(ActualizarTallerSalidaRequest $request, int $matricula): RedirectResponse
    {
        $anio = $this->resolverAnio($request);
        $tallerRaw = $request->validated('taller_id');
        $tallerId = $tallerRaw !== null && (int) $tallerRaw > 0 ? (int) $tallerRaw : null;

        $this->salidasService->actualizarTallerOpcional(
            matriculaId: $matricula,
            anioEscolarId: (int) ($anio['id'] ?? 0),
            tallerId: $tallerId,
            usuarioId: (int) $request->user()->id,
        );

        return redirect()
            ->back()
            ->with('exito', 'Taller del estudiante actualizado correctamente.');
    }

    public function reactivar(ReactivarEstudianteTallerRequest $request, int $matricula): RedirectResponse
    {
        $anio = $this->resolverAnio($request);
        $motivo = trim((string) ($request->validated('motivo') ?? ''));

        $this->salidasService->reactivar(
            matriculaId: $matricula,
            anioEscolarId: (int) ($anio['id'] ?? 0),
            motivo: $motivo !== '' ? $motivo : 'Reactivación autorizada por Subdirección de Talleres',
        );

        return redirect()
            ->back()
            ->with('exito', 'Estudiante reactivado nuevamente en las listas activas del año escolar.');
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

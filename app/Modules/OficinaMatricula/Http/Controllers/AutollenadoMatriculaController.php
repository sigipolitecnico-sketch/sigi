<?php

namespace App\Modules\OficinaMatricula\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Services\AutollenadoMatriculaService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/** Autollenado de Nueva matrícula por documento o código SIAGIE (datos ya registrados en SIGI). */
final class AutollenadoMatriculaController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly AutollenadoMatriculaService $autollenado,
    ) {}

    public function __invoke(Request $request): JsonResponse
    {
        Gate::authorize('create', Matricula::class);

        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anio = ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null) ?? $this->anioEscolarService->anioActivo();

        return response()->json($this->autollenado->buscar(
            $request->query('numero_documento'),
            $request->query('codigo_siagie'),
            (int) ($anio['id'] ?? 0),
        ));
    }
}

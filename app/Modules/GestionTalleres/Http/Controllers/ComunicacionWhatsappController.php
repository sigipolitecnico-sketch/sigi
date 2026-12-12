<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GestionTalleres\Http\Requests\RegistrarRecordatorioWhatsappRequest;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\GestionTalleres\Services\ComunicacionesWhatsappService;
use App\Modules\GestionTalleres\Services\ReportesDeudasTalleresService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;

final class ComunicacionWhatsappController extends Controller
{
    public function __construct(
        private readonly ComunicacionesWhatsappService $whatsappService,
        private readonly ReportesDeudasTalleresService $reportesService,
    ) {}

    public function resumenHistorial(int $estudiante): JsonResponse
    {
        Gate::authorize('verResumenHistorial', ComunicacionApoderado::class);

        $resumen = $this->reportesService->resumenTextoHistorial($estudiante);

        return response()->json([
            'texto' => $resumen['texto'],
            'ficha_pdf_url' => route('talleres.estudiantes.ficha-deudas', $estudiante),
        ]);
    }

    public function store(RegistrarRecordatorioWhatsappRequest $request): JsonResponse|RedirectResponse
    {
        $resultado = $this->whatsappService->registrarRecordatorio(
            $request->validated(),
            (int) $request->user()->id,
        );

        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => 'Comunicación al apoderado registrada correctamente.',
                'whatsapp_url' => $resultado['whatsapp_url'],
                'total_envios_anio' => $resultado['total_envios_anio'],
                'adjuntar_historial' => $resultado['adjuntar_historial'],
                'ficha_pdf_url' => $resultado['ficha_pdf_url'],
            ]);
        }

        return redirect()
            ->back()
            ->with('exito', 'Recordatorio registrado en el historial de comunicaciones al apoderado.');
    }
}

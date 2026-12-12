<?php

namespace App\Modules\GestionTalleres\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Http\Requests\CorregirPagoEstudianteRequest;
use App\Modules\GestionTalleres\Http\Requests\EditarPagoAnioAnteriorRequest;
use App\Modules\GestionTalleres\Http\Requests\RegistrarDevolucionPagoRequest;
use App\Modules\GestionTalleres\Http\Requests\RegistrarPagoAnioAnteriorRequest;
use App\Modules\GestionTalleres\Http\Requests\RegistrarPagoEstudianteRequest;
use App\Modules\GestionTalleres\Http\Requests\RegistrarPagosMasivosRequest;
use App\Modules\GestionTalleres\Http\Requests\RevertirPagoEstudianteRequest;
use App\Modules\GestionTalleres\Models\DevolucionPago;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\AlmacenamientoEvidenciaDriveService;
use App\Modules\GestionTalleres\Services\AnularCuotaAnioAnteriorService;
use App\Modules\GestionTalleres\Services\EditarPagoAnioAnteriorService;
use App\Modules\GestionTalleres\Services\PagosEstudianteService;
use App\Modules\GestionTalleres\Services\RegistrarDevolucionPagoService;
use App\Modules\GestionTalleres\Services\RegistrarPagosMasivosService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\Response;

final class PagoTallerController extends Controller
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly PagosEstudianteService $pagosService,
        private readonly RegistrarPagosMasivosService $pagosMasivosService,
        private readonly AlmacenamientoEvidenciaDriveService $evidenciaDriveService,
    ) {}

    public function registrar(RegistrarPagoEstudianteRequest $request, PagoEstudiante $pago): RedirectResponse|JsonResponse
    {
        $actualizado = $this->pagosService->registrar(
            $pago,
            $request->validated(),
            $request->file('evidencia'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => 'Pago registrado correctamente.',
                'pago' => $this->formatearPagoJson($actualizado),
            ]);
        }

        return redirect()
            ->back()
            ->with('exito', 'Pago registrado correctamente.');
    }

    public function registrarLote(RegistrarPagosMasivosRequest $request, int $taller): RedirectResponse|JsonResponse
    {
        $anioId = $request->resolverAnioContextoId();
        Gate::authorize('registrarEnTaller', [PagoEstudiante::class, $taller, $anioId]);

        /** @var Authorizable&Authenticatable $usuario */
        $usuario = $request->user();
        $validados = $request->validated();
        /** @var list<array<string, mixed>> $items */
        $items = array_values($validados['items'] ?? []);

        /** @var array<int, UploadedFile|null> $archivos */
        $archivos = [];
        foreach (array_keys($request->input('items', [])) as $pos => $claveOriginal) {
            $archivo = $request->file("items.{$claveOriginal}.evidencia");
            $archivos[$pos] = $archivo instanceof UploadedFile ? $archivo : null;
        }

        $actualizados = $this->pagosMasivosService->ejecutar(
            usuario: $usuario,
            tallerId: $taller,
            anioEscolarId: $anioId,
            items: $items,
            archivosPorIndice: $archivos,
        );

        $mensaje = sprintf('Se guardaron %d registro(s) de pago correctamente.', count($actualizados));

        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => $mensaje,
                'procesados' => count($actualizados),
                'pagos' => array_map(fn (PagoEstudiante $p) => $this->formatearPagoJson($p), $actualizados),
            ]);
        }

        return redirect()
            ->back()
            ->with('exito', $mensaje);
    }

    public function corregir(CorregirPagoEstudianteRequest $request, PagoEstudiante $pago): RedirectResponse|JsonResponse
    {
        $actualizado = $this->pagosService->corregir(
            $pago,
            $request->validated(),
            $request->file('evidencia'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => 'Comprobante corregido con registro en auditoría.',
                'pago' => $this->formatearPagoJson($actualizado),
            ]);
        }

        return redirect()
            ->back()
            ->with('exito', 'Comprobante corregido correctamente con respaldo en auditoría.');
    }

    public function revertir(RevertirPagoEstudianteRequest $request, PagoEstudiante $pago): RedirectResponse|JsonResponse
    {
        $actualizado = $this->pagosService->revertirADeuda(
            $pago,
            (string) $request->validated('motivo'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => 'Pago revertido a estado de deuda.',
                'pago' => $this->formatearPagoJson($actualizado),
            ]);
        }

        return redirect()
            ->back()
            ->with('exito', 'El pago fue revertido a deuda dejando constancia en auditoría.');
    }

    public function registrarAnioAnterior(RegistrarPagoAnioAnteriorRequest $request, int $estudiante): RedirectResponse|JsonResponse
    {
        $idSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anio = ($idSesion > 0 ? $this->anioEscolarService->obtener($idSesion) : null)
            ?? $this->anioEscolarService->anioActivo();
        $anioId = (int) ($anio['id'] ?? 0);

        $creado = $this->pagosService->registrarPagoAnioAnterior(
            estudianteId: $estudiante,
            anioRecaudacionId: $anioId,
            datos: $request->validated(),
            evidencia: $request->file('evidencia'),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'mensaje' => 'Pago de año anterior registrado correctamente.',
                'pago' => $this->formatearPagoJson($creado),
            ]);
        }

        return redirect()
            ->back()
            ->with('exito', $creado->estado === 'deuda'
                ? "Deuda del año {$creado->anio_correspondiente} registrada: aparece en Deudores hasta que se pague."
                : ($creado->cuenta_en_estadisticas
                    ? "Pago del año {$creado->anio_correspondiente} registrado y sumado a la recaudación del año {$anio['anio']}."
                    : "Pago del año {$creado->anio_correspondiente} registrado (no cuenta en las estadísticas del año)."));
    }

    public function editarAnioAnterior(EditarPagoAnioAnteriorRequest $request, PagoEstudiante $pago, EditarPagoAnioAnteriorService $editar): RedirectResponse
    {
        $editar->editar($pago, $request->validated(), $request->file('evidencia'));

        return redirect()->back()->with('exito', 'Pago de año anterior actualizado.');
    }

    public function anularAnioAnterior(Request $request, PagoEstudiante $pago, AnularCuotaAnioAnteriorService $servicio): RedirectResponse
    {
        // Solo la Subdirectora (misma regla que editar cuotas de años anteriores)
        abort_unless($request->user()?->can('talleres.pagos.registrar') && $request->user()?->can('talleres.ver_todos'), 403);
        $datos = $request->validate(['motivo' => ['required', 'string', 'min:3', 'max:1000']], ['motivo.required' => 'El motivo de la anulación es obligatorio.']);
        $servicio->anular($pago, $datos['motivo'], (int) $request->user()->id);

        return redirect()->back()->with('exito', 'Cuota anulada: queda en el historial con su motivo y ya no figura como deuda.');
    }

    public function devolver(RegistrarDevolucionPagoRequest $request, PagoEstudiante $pago, RegistrarDevolucionPagoService $servicio): RedirectResponse
    {
        Gate::authorize('devolver', $pago);
        $servicio->registrar($pago, $request->validated(), (int) $request->user()->id, $request->file('constancia'));

        return redirect()->back()->with('exito', 'Devolución registrada; queda en el historial del alumno.');
    }

    public function constanciaDevolucion(Request $request, DevolucionPago $devolucion, AlmacenamientoEvidenciaDriveService $almacenamiento): Response
    {
        abort_unless($request->user()?->can('talleres.pagos.devolver') && $devolucion->constancia_ubicacion, 404);

        return $almacenamiento->responderArchivo($devolucion->constancia_ubicacion, $devolucion->constancia_nombre, $devolucion->constancia_mime);
    }

    public function evidencia(Request $request, PagoEstudiante $pago): Response
    {
        $pago->loadMissing('inscripcion');
        Gate::authorize('verEvidencia', $pago);

        return $this->evidenciaDriveService->responderEvidencia($pago);
    }

    /**
     * @return array<string, mixed>
     */
    private function formatearPagoJson(PagoEstudiante $p): array
    {
        $p->loadMissing('concepto');

        return [
            'id' => (int) $p->id,
            'inscripcion_id' => $p->inscripcion_id !== null ? (int) $p->inscripcion_id : null,
            'concepto_pago_id' => $p->concepto_pago_id !== null ? (int) $p->concepto_pago_id : null,
            'concepto_nombre' => $p->es_pago_anio_anterior
                ? (string) ($p->concepto_libre_nombre ?? 'Cuota de Taller')
                : ($p->concepto?->nombre ?? 'Concepto'),
            'es_pago_anio_anterior' => (bool) $p->es_pago_anio_anterior,
            'anio_correspondiente' => $p->anio_correspondiente,
            'monto' => (float) $p->monto,
            'estado' => (string) $p->estado,
            'voucher_numero' => $p->voucher_numero,
            'voucher_fecha' => $p->voucher_fecha?->toDateString(),
            'monto_pagado' => $p->monto_pagado !== null ? (float) $p->monto_pagado : null,
            'saldo_pendiente' => $p->saldoPendiente(),
            'regularizado_en_anio_cerrado' => (bool) $p->regularizado_en_anio_cerrado,
            'evidencia_drive_id' => $p->evidencia_drive_id,
            'evidencia_nombre' => $p->evidencia_nombre,
            'evidencia_mime' => $p->evidencia_mime,
            'evidencia_estado' => $p->evidencia_estado,
            'tiene_evidencia' => $p->evidencia_drive_id !== null || $p->evidencia_temp_path !== null,
            'nota' => $p->nota,
        ];
    }
}

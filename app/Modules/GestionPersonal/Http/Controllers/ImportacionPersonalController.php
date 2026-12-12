<?php

namespace App\Modules\GestionPersonal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GestionPersonal\Exports\PlantillaPersonalExport;
use App\Modules\GestionPersonal\Http\Requests\ConfirmarImportacionPersonalRequest;
use App\Modules\GestionPersonal\Http\Requests\PrevisualizarImportacionPersonalRequest;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Services\ImportarPersonalExcelService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

final class ImportacionPersonalController extends Controller
{
    public function __construct(
        private readonly ImportarPersonalExcelService $importador,
    ) {}

    public function index(Request $request): Response
    {
        Gate::authorize('importar', Personal::class);

        $loteId = $request->query('lote');

        return Inertia::render('GestionPersonal/Importar', [
            'moduloActual' => 'personal',
            'previsualizacion' => is_string($loteId)
                ? $this->importador->obtenerPrevisualizacion($loteId)
                : null,
        ]);
    }

    public function plantilla(): BinaryFileResponse
    {
        Gate::authorize('importar', Personal::class);

        return Excel::download(new PlantillaPersonalExport, 'plantilla_personal_sigi.xlsx');
    }

    public function previsualizar(PrevisualizarImportacionPersonalRequest $request): RedirectResponse
    {
        $resumen = $this->importador->previsualizar($request->file('archivo'));

        return redirect()->route('personal.importar.index', [
            'lote' => $resumen['lote_id'],
        ]);
    }

    public function confirmar(ConfirmarImportacionPersonalRequest $request): RedirectResponse
    {
        $datos = $request->validated();
        $resultado = $this->importador->confirmar(
            (string) $datos['lote_id'],
            (bool) ($datos['omitir_errores'] ?? false),
        );

        return redirect()
            ->route('personal.index')
            ->with(
                'exito',
                "Importación completada: {$resultado['creados']} nuevos, {$resultado['actualizados']} actualizados y {$resultado['omitidos']} omitidos.",
            );
    }
}

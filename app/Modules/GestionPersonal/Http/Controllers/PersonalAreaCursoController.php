<?php

namespace App\Modules\GestionPersonal\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\GestionPersonal\Http\Requests\SincronizarAreasCursosRequest;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Services\CargaHorariaPersonalService;
use Illuminate\Http\RedirectResponse;

final class PersonalAreaCursoController extends Controller
{
    public function __construct(
        private readonly CargaHorariaPersonalService $cargaHoraria,
    ) {}

    public function sincronizar(SincronizarAreasCursosRequest $request, Personal $personal): RedirectResponse
    {
        $actualizado = $this->cargaHoraria->sincronizar(
            $personal,
            $request->validated('areas_cursos', []),
        );

        return back()->with(
            'exito',
            "Carga horaria de {$actualizado->nombreCompleto()} actualizada ({$actualizado->total_horas} h).",
        );
    }
}

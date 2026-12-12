<?php

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\ContextoSesionService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::get('/', function (Request $request, ContextoSesionService $contexto) {
    if (! Auth::check()) {
        return redirect()->route('login');
    }

    /** @var Usuario $usuario */
    $usuario = $request->user();

    return redirect()->to($contexto->rutaInicialPara($usuario));
})->name('home');

// Ya no existe la pantalla de "Panel Institucional" (listaba permisos): /panel lleva al módulo del rol activo.
Route::middleware('auth')->group(function () {
    Route::get('/panel', function (Request $request, ContextoSesionService $contexto) {
        /** @var Usuario $usuario */
        $usuario = $request->user();
        $destino = $contexto->rutaInicialPara($usuario);
        abort_if($destino === route('panel'), 403, 'Su rol no tiene módulos asignados.');

        return redirect()->to($destino);
    })->name('panel');
});

<?php

use App\Modules\GestionPersonal\Http\Controllers\EstadoPersonalController;
use App\Modules\GestionPersonal\Http\Controllers\ImportacionPersonalController;
use App\Modules\GestionPersonal\Http\Controllers\PersonalAreaCursoController;
use App\Modules\GestionPersonal\Http\Controllers\PersonalController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('personal')->name('personal.')->group(function () {
    Route::get('/', [PersonalController::class, 'index'])->name('index');
    Route::get('/sugerencias', [PersonalController::class, 'sugerencias'])->name('sugerencias');
    Route::get('/crear', [PersonalController::class, 'create'])->name('create');
    Route::post('/', [PersonalController::class, 'store'])->name('store');

    Route::get('/importar', [ImportacionPersonalController::class, 'index'])->name('importar.index');
    Route::get('/importar/plantilla', [ImportacionPersonalController::class, 'plantilla'])->name('importar.plantilla');
    Route::post('/importar/previsualizar', [ImportacionPersonalController::class, 'previsualizar'])->name('importar.previsualizar');
    Route::post('/importar/confirmar', [ImportacionPersonalController::class, 'confirmar'])->name('importar.confirmar');

    Route::get('/{personal}/editar', [PersonalController::class, 'edit'])->name('edit');
    Route::put('/{personal}', [PersonalController::class, 'update'])->name('update');

    Route::put('/{personal}/areas-cursos', [PersonalAreaCursoController::class, 'sincronizar'])->name('areas-cursos.sincronizar');
    Route::post('/{personal}/inactivar', [EstadoPersonalController::class, 'inactivar'])->name('inactivar');
    Route::post('/{personal}/reactivar', [EstadoPersonalController::class, 'reactivar'])->name('reactivar');
});

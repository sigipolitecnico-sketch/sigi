<?php

use App\Modules\OficinaMatricula\Http\Controllers\AutollenadoMatriculaController;
use App\Modules\OficinaMatricula\Http\Controllers\DerivacionDocumentoController;
use App\Modules\OficinaMatricula\Http\Controllers\EstadoMatriculaController;
use App\Modules\OficinaMatricula\Http\Controllers\EstudianteController;
use App\Modules\OficinaMatricula\Http\Controllers\MatriculaController;
use App\Modules\OficinaMatricula\Http\Controllers\NominaImportExportController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('oficina')->name('oficina.')->group(function () {
    // Lectura y consultas (disponibles tambien en anios cerrados en modo solo lectura)
    Route::get('/', [MatriculaController::class, 'portada'])->name('index');
    Route::get('/matriculas', [MatriculaController::class, 'index'])->name('matriculas.index');
    Route::get('/matriculas/sugerencias', [MatriculaController::class, 'sugerencias'])->name('matriculas.sugerencias');
    Route::get('/matriculas/crear', [MatriculaController::class, 'create'])->name('matriculas.create');

    Route::get('/matriculas/autollenado', AutollenadoMatriculaController::class)->name('matriculas.autollenado');

    Route::get('/estudiantes', [EstudianteController::class, 'index'])->name('estudiantes.index');
    Route::get('/estudiantes/sugerencias', [EstudianteController::class, 'sugerencias'])->name('estudiantes.sugerencias');
    Route::get('/estudiantes/{estudiante}/ficha-pdf', [EstudianteController::class, 'descargarFichaPdf'])->name('estudiantes.ficha.pdf');
    Route::get('/estudiantes/{estudiante}/editar', [EstudianteController::class, 'edit'])->name('estudiantes.edit');
    Route::get('/apoderados/buscar', [EstudianteController::class, 'buscarApoderados'])->name('apoderados.buscar');

    Route::get('/nominas/importar', [NominaImportExportController::class, 'importarIndex'])->name('nominas.importar.index');
    Route::get('/nominas/plantilla', [NominaImportExportController::class, 'plantilla'])->name('nominas.plantilla');
    Route::get('/nominas/exportar/excel', [NominaImportExportController::class, 'exportarExcel'])->name('nominas.exportar.excel');
    Route::get('/nominas/exportar/pdf', [NominaImportExportController::class, 'exportarPdf'])->name('nominas.exportar.pdf');

    Route::get('/derivaciones', [DerivacionDocumentoController::class, 'index'])->name('derivaciones.index');
    Route::get('/derivaciones/sugerencias', [DerivacionDocumentoController::class, 'sugerencias'])->name('derivaciones.sugerencias');
    Route::get('/derivaciones/personal', [DerivacionDocumentoController::class, 'buscarPersonal'])->name('derivaciones.personal');
    Route::get('/derivaciones/exportar/excel', [DerivacionDocumentoController::class, 'exportarExcel'])->name('derivaciones.exportar.excel');
    Route::get('/derivaciones/exportar/pdf', [DerivacionDocumentoController::class, 'exportarPdf'])->name('derivaciones.exportar.pdf');

    // Rutas anuales de escritura protegidas por el candado central anio.editable
    Route::middleware('anio.editable')->group(function () {
        Route::post('/matriculas', [MatriculaController::class, 'store'])->name('matriculas.store');
        Route::put('/matriculas/{matricula}', [MatriculaController::class, 'update'])->name('matriculas.update');

        Route::post('/matriculas/{matricula}/estado', [EstadoMatriculaController::class, 'cambiarEstado'])->name('matriculas.estado');

        Route::put('/estudiantes/{estudiante}', [EstudianteController::class, 'update'])->name('estudiantes.update');

        Route::post('/nominas/importar/previsualizar', [NominaImportExportController::class, 'previsualizar'])->name('nominas.importar.previsualizar');
        Route::post('/nominas/importar/confirmar', [NominaImportExportController::class, 'confirmar'])->name('nominas.importar.confirmar');

        Route::post('/derivaciones', [DerivacionDocumentoController::class, 'store'])->name('derivaciones.store');
        Route::put('/derivaciones/{derivacion}', [DerivacionDocumentoController::class, 'update'])->name('derivaciones.update');
        Route::post('/derivaciones/{derivacion}/anular', [DerivacionDocumentoController::class, 'anular'])->name('derivaciones.anular');
    });
});

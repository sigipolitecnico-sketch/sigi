<?php

use App\Modules\GestionTalleres\Http\Controllers\ComunicacionWhatsappController;
use App\Modules\GestionTalleres\Http\Controllers\ConceptoPagoController;
use App\Modules\GestionTalleres\Http\Controllers\ImportacionEstudiantesTalleresController;
use App\Modules\GestionTalleres\Http\Controllers\InscripcionTallerController;
use App\Modules\GestionTalleres\Http\Controllers\ModuloFormativoController;
use App\Modules\GestionTalleres\Http\Controllers\PagoTallerController;
use App\Modules\GestionTalleres\Http\Controllers\ReportesDeudasController;
use App\Modules\GestionTalleres\Http\Controllers\TalleresPanelController;
use App\Modules\GestionTalleres\Http\Controllers\TrasladadosRetiradosController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('talleres')->name('talleres.')->group(function () {
    // Vistas de consulta y descarga (disponibles tambien en anios cerrados en modo solo lectura)
    Route::get('/', [TalleresPanelController::class, 'index'])->name('index');
    Route::get('/listado', [TalleresPanelController::class, 'listado'])->name('listado');
    Route::get('/asignacion', [InscripcionTallerController::class, 'pendientes'])->name('asignacion.index');
    Route::get('/cambios', [InscripcionTallerController::class, 'cambios'])->name('cambios.index');
    Route::get('/configuracion', [TalleresPanelController::class, 'configuracion'])->name('configuracion.index');

    Route::get('/conceptos', [ConceptoPagoController::class, 'index'])->name('conceptos.index');
    Route::get('/modulos', [ModuloFormativoController::class, 'index'])->name('modulos.index');
    Route::get('/modulos/{modulo}', [ModuloFormativoController::class, 'show'])->name('modulos.show');
    Route::get('/modulos/{modulo}/exportar/excel', [ModuloFormativoController::class, 'exportarExcel'])->name('modulos.exportar.excel');
    Route::get('/modulos/{modulo}/exportar/pdf', [ModuloFormativoController::class, 'exportarPdf'])->name('modulos.exportar.pdf');

    Route::get('/importar', [ImportacionEstudiantesTalleresController::class, 'index'])->name('importar.index');
    Route::get('/importar/plantilla', [ImportacionEstudiantesTalleresController::class, 'plantilla'])->name('importar.plantilla');

    Route::get('/trasladados-retirados', [TrasladadosRetiradosController::class, 'index'])->name('trasladados-retirados.index');

    Route::get('/deudores', [ReportesDeudasController::class, 'index'])->name('deudores.index');
    Route::get('/deudores/exportar/excel', [ReportesDeudasController::class, 'exportarExcel'])->name('deudores.exportar.excel');
    Route::get('/deudores/exportar/pdf', [ReportesDeudasController::class, 'exportarPdf'])->name('deudores.exportar.pdf');
    Route::get('/estudiantes/{estudiante}/historial', [ReportesDeudasController::class, 'fichaEstudianteShow'])->name('estudiantes.historial');
    Route::get('/estudiantes/{estudiante}/ficha-deudas', [ReportesDeudasController::class, 'fichaEstudiantePdf'])->name('estudiantes.ficha-deudas');
    Route::get('/estudiantes/{estudiante}/resumen-historial', [ComunicacionWhatsappController::class, 'resumenHistorial'])->name('whatsapp.resumen-historial');

    Route::get('/pagos/{pago}/evidencia', [PagoTallerController::class, 'evidencia'])->name('pagos.evidencia');

    Route::get('/{taller}', [TalleresPanelController::class, 'show'])
        ->whereNumber('taller')
        ->name('show');
    Route::get('/{taller}/modo-lote', [TalleresPanelController::class, 'modoLote'])
        ->whereNumber('taller')
        ->name('modo-lote');

    // Unica excepcion permitida en anio cerrado: registrar deuda o saldo parcial pendiente (SOLO Subdirectora con talleres.pagos.regularizar_cerrado)
    Route::middleware('anio.editable:talleres.pagos.regularizar_cerrado')->group(function () {
        Route::post('/pagos/{pago}/registrar', [PagoTallerController::class, 'registrar'])->name('pagos.registrar');
        Route::post('/{taller}/pagos/lote', [PagoTallerController::class, 'registrarLote'])
            ->whereNumber('taller')
            ->name('pagos.lote');
    });

    // Operaciones de escritura estrictamente bloqueadas en anios cerrados para TODOS los roles
    Route::middleware('anio.editable')->group(function () {
        Route::post('/modulos-formativos', [ModuloFormativoController::class, 'store'])->name('modulos.store');
        Route::put('/modulos-formativos/{modulo}', [ModuloFormativoController::class, 'update'])->name('modulos.update');

        Route::post('/conceptos-pago', [ConceptoPagoController::class, 'store'])->name('conceptos.store');
        Route::put('/conceptos-pago/{concepto}', [ConceptoPagoController::class, 'update'])->name('conceptos.update');

        Route::post('/inscripciones/asignar', [InscripcionTallerController::class, 'store'])->name('inscripciones.store');
        Route::post('/inscripciones/{inscripcion}/cambiar', [InscripcionTallerController::class, 'cambiar'])->name('inscripciones.cambiar');

        Route::post('/importar/previsualizar', [ImportacionEstudiantesTalleresController::class, 'previsualizar'])->name('importar.previsualizar');
        Route::post('/importar/confirmar', [ImportacionEstudiantesTalleresController::class, 'confirmar'])->name('importar.confirmar');

        Route::post('/trasladados-retirados', [TrasladadosRetiradosController::class, 'store'])->name('trasladados-retirados.store');
        Route::put('/trasladados-retirados/{matricula}/taller', [TrasladadosRetiradosController::class, 'actualizarTaller'])->name('trasladados-retirados.taller');
        Route::post('/trasladados-retirados/{matricula}/reactivar', [TrasladadosRetiradosController::class, 'reactivar'])->name('trasladados-retirados.reactivar');

        Route::put('/pagos-anteriores/{pago}', [PagoTallerController::class, 'editarAnioAnterior'])->name('pagos-anteriores.update');
        Route::post('/pagos-anteriores/{pago}/anular', [PagoTallerController::class, 'anularAnioAnterior'])->name('pagos-anteriores.anular');
        Route::post('/estudiantes/{estudiante}/pagos-anteriores', [PagoTallerController::class, 'registrarAnioAnterior'])->name('estudiantes.pagos-anteriores.store');

        Route::post('/pagos/{pago}/corregir', [PagoTallerController::class, 'corregir'])->name('pagos.corregir');
        Route::post('/pagos/{pago}/revertir', [PagoTallerController::class, 'revertir'])->name('pagos.revertir');
        Route::post('/pagos/{pago}/devolucion', [PagoTallerController::class, 'devolver'])->name('pagos.devolucion');
        Route::get('/devoluciones/{devolucion}/constancia', [PagoTallerController::class, 'constanciaDevolucion'])->name('devoluciones.constancia');

        Route::post('/comunicaciones/whatsapp', [ComunicacionWhatsappController::class, 'store'])->name('whatsapp.store');
    });
});

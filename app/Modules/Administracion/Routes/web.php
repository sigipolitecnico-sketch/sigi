<?php

use App\Modules\Administracion\Http\Controllers\AnioEscolarController;
use App\Modules\Administracion\Http\Controllers\AsignacionJefeTallerController;
use App\Modules\Administracion\Http\Controllers\CatalogoTallerController;
use App\Modules\Administracion\Http\Controllers\ContextoSesionController;
use App\Modules\Administracion\Http\Controllers\CredencialesUsuarioController;
use App\Modules\Administracion\Http\Controllers\EstadoCuentaUsuarioController;
use App\Modules\Administracion\Http\Controllers\EstructuraAcademicaController;
use App\Modules\Administracion\Http\Controllers\RolUsuarioController;
use App\Modules\Administracion\Http\Controllers\SesionController;
use App\Modules\Administracion\Http\Controllers\UsuarioController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [SesionController::class, 'create'])->name('login');
    Route::post('/login', [SesionController::class, 'store'])->name('login.store');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [SesionController::class, 'destroy'])->name('logout');
    Route::post('/sesion/rol-activo', [ContextoSesionController::class, 'cambiarRol'])->name('sesion.rol-activo');
    Route::post('/sesion/anio-escolar', [ContextoSesionController::class, 'cambiarAnio'])->name('sesion.anio-escolar');

    // ---- Modulo Administracion y Configuracion ----
    Route::prefix('administracion')->name('administracion.')->group(function () {
        // Portada y gestion de usuarios, credenciales, roles con historial y sesiones (continuo)
        Route::get('/', [UsuarioController::class, 'portada'])->name('index');
        Route::get('/usuarios', [UsuarioController::class, 'index'])->name('usuarios.index');
        Route::get('/usuarios/sugerencias', [UsuarioController::class, 'sugerencias'])->name('usuarios.sugerencias');
        Route::post('/usuarios', [UsuarioController::class, 'store'])->name('usuarios.store');
        Route::put('/usuarios/{usuario}/credenciales', [CredencialesUsuarioController::class, 'update'])->name('usuarios.credenciales');
        Route::post('/usuarios/{usuario}/roles', [RolUsuarioController::class, 'asignar'])->name('usuarios.roles.asignar');
        Route::post('/usuarios/{usuario}/roles/retirar', [RolUsuarioController::class, 'retirar'])->name('usuarios.roles.retirar');
        Route::post('/usuarios/{usuario}/bloquear', [EstadoCuentaUsuarioController::class, 'bloquear'])->name('usuarios.bloquear');
        Route::post('/usuarios/{usuario}/desbloquear', [EstadoCuentaUsuarioController::class, 'desbloquear'])->name('usuarios.desbloquear');
        Route::post('/usuarios/{usuario}/forzar-cierre', [EstadoCuentaUsuarioController::class, 'forzarCierreSesion'])->name('usuarios.forzar-cierre');

        // Ciclo de anios escolares y grados (global)
        Route::get('/estructura', [AnioEscolarController::class, 'index'])->name('estructura.index');
        Route::post('/anios', [AnioEscolarController::class, 'store'])->name('anios.store');
        Route::post('/anios/{anioEscolar}/activar', [AnioEscolarController::class, 'activar'])->name('anios.activar');
        Route::post('/anios/{anioEscolar}/cerrar', [AnioEscolarController::class, 'cerrar'])->name('anios.cerrar');
        Route::put('/grados/{grado}', [EstructuraAcademicaController::class, 'actualizarGrado'])->name('grados.update');

        // Secciones anuales (protegidas con candado central anio.editable)
        Route::middleware('anio.editable')->group(function () {
            Route::post('/anios/{anioEscolar}/secciones', [EstructuraAcademicaController::class, 'crearSeccion'])->name('secciones.store');
            Route::post('/anios/{anioEscolar}/secciones/lote', [EstructuraAcademicaController::class, 'generarLoteSecciones'])->name('secciones.lote');
            Route::put('/anios/{anioEscolar}/secciones/{seccion}', [EstructuraAcademicaController::class, 'actualizarSeccion'])->name('secciones.update');
        });

        // Catalogo global de talleres
        Route::get('/talleres', [CatalogoTallerController::class, 'index'])->name('talleres.index');
        Route::post('/talleres', [CatalogoTallerController::class, 'store'])->name('talleres.store');
        Route::put('/talleres/{taller}', [CatalogoTallerController::class, 'update'])->name('talleres.update');
        Route::post('/talleres/{taller}/estado', [CatalogoTallerController::class, 'cambiarEstado'])->name('talleres.estado');

        // Asignacion anual de talleres a Jefes de Taller (protegida con anio.editable)
        Route::middleware('anio.editable')->group(function () {
            Route::post('/anios/{anioEscolar}/jefes-taller', [AsignacionJefeTallerController::class, 'store'])->name('jefes.store');
            Route::post('/anios/{anioEscolar}/jefes-taller/{asignacion}/finalizar', [AsignacionJefeTallerController::class, 'finalizar'])->name('jefes.finalizar');
        });
    });
});

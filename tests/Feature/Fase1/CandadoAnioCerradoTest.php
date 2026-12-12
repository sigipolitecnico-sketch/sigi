<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $this->anioCerrado = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-22',
    ]);

    Route::middleware(['web', 'auth', 'anio.editable'])->group(function () {
        Route::get('/_test/modulo-anual/consulta', fn () => response()->json(['ok' => true]));
        Route::post('/_test/modulo-anual/escritura', fn () => response()->json(['ok' => true]));
    });

    Route::middleware(['web', 'auth', 'anio.editable:talleres.pagos.regularizar_cerrado'])
        ->post('/_test/talleres/pagos/regularizar-cerrado', fn () => response()->json(['regularizado' => true]));
});

it('permite lectura y escritura en anio activo pero bloquea escrituras normales en anio cerrado incluso a la Subdirectora', function () {
    $admin = Usuario::where('usuario', 'admin')->firstOrFail();

    // En anio activo: escritura permitida
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post('/_test/modulo-anual/escritura')
        ->assertOk();

    // En anio cerrado: lectura permitida
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->get('/_test/modulo-anual/consulta')
        ->assertOk();

    // En anio cerrado: escritura general (revertir/editar/matricular) bloqueada incluso para Subdirectora
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post('/_test/modulo-anual/escritura')
        ->assertForbidden();
});

it('permite regularizar pagos en anio cerrado unicamente al rol activo Subdirectora y lo bloquea al Jefe de Taller', function () {
    $admin = Usuario::where('usuario', 'admin')->firstOrFail();

    // Subdirectora de Talleres en la ruta excepcional: PERMITIDO
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post('/_test/talleres/pagos/regularizar-cerrado')
        ->assertOk()
        ->assertJson(['regularizado' => true]);

    // Jefe de Taller en la misma ruta y anio cerrado: PROHIBIDO (100% solo lectura)
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post('/_test/talleres/pagos/regularizar-cerrado')
        ->assertForbidden();

    // Administrador en esa ruta y anio cerrado: PROHIBIDO (exclusivo Subdirectora)
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_ADMIN,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post('/_test/talleres/pagos/regularizar-cerrado')
        ->assertForbidden();
});

it('bloquea escrituras si el cuerpo envia un anio_escolar_id cerrado aunque la sesion apunte al anio activo', function () {
    $admin = Usuario::where('usuario', 'admin')->firstOrFail();

    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_OFICINISTA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post('/_test/modulo-anual/escritura', [
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->assertForbidden();
});

it('evalua consistentemente el Gate central anio.editable', function () {
    $admin = Usuario::where('usuario', 'admin')->firstOrFail();
    $this->actingAs($admin);

    session(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioCerrado->id]);
    expect(Gate::allows('anio.editable', [$this->anioCerrado->id, false]))->toBeFalse()
        ->and(Gate::allows('anio.editable', [$this->anioCerrado->id, true]))->toBeFalse();

    session(['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioCerrado->id]);
    expect(Gate::allows('anio.editable', [$this->anioCerrado->id, false]))->toBeFalse()
        ->and(Gate::allows('anio.editable', [$this->anioCerrado->id, true]))->toBeTrue()
        ->and(Gate::allows('anio.editable', [$this->anioActivo->id, false]))->toBeTrue();
});

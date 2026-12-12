<?php

use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\Shared\Exceptions\BorradoFisicoProhibido;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anio2026 = AnioEscolar::query()->where('anio', 2026)->firstOrFail();
});

it('crea, renombra, desactiva y reactiva talleres del catalogo sin permitir borrado fisico', function () {
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.talleres.store'), [
            'codigo' => 'robo',
            'nombre' => 'Robótica Educativa',
        ])
        ->assertRedirect();

    $taller = Taller::query()->where('codigo', 'ROBO')->firstOrFail();
    expect($taller->nombre)->toBe('Robótica Educativa')
        ->and($taller->activo)->toBeTrue();

    // Renombrar
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->put(route('administracion.talleres.update', $taller->id), [
            'codigo' => 'ROBO',
            'nombre' => 'Robótica y Mecatrónica',
            'activo' => true,
        ])
        ->assertRedirect();

    expect($taller->fresh()->nombre)->toBe('Robótica y Mecatrónica');

    // Desactivar sin perder registro
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.talleres.estado', $taller->id), [
            'activo' => false,
        ])
        ->assertRedirect();

    expect($taller->fresh()->activo)->toBeFalse();

    // Cero borrado fisico
    expect(fn () => $taller->delete())->toThrow(BorradoFisicoProhibido::class);
});

it('asigna y reasigna Jefes de Taller cerrando la asignacion previa con fecha_fin y bloquea cambios en anio cerrado', function () {
    $tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();

    $p1 = Personal::create(['nombres' => 'Miguel', 'apellido_paterno' => 'Paredes', 'dni' => '40001111']);
    $jefe1 = Usuario::create(['personal_id' => $p1->id, 'usuario' => 'mparedes', 'password' => 'clave123', 'activo' => true]);
    $jefe1->assignRole(Permisos::ROL_JEFE_TALLER);

    $p2 = Personal::create(['nombres' => 'Sonia', 'apellido_paterno' => 'Lozano', 'dni' => '40002222']);
    $jefe2 = Usuario::create(['personal_id' => $p2->id, 'usuario' => 'slozano', 'password' => 'clave123', 'activo' => true]);
    $jefe2->assignRole(Permisos::ROL_JEFE_TALLER);

    $pOfi = Personal::create(['nombres' => 'Ana', 'apellido_paterno' => 'Diaz', 'dni' => '40003333']);
    $oficinista = Usuario::create(['personal_id' => $pOfi->id, 'usuario' => 'adiaz', 'password' => 'clave123', 'activo' => true]);
    $oficinista->assignRole(Permisos::ROL_OFICINISTA);

    // Rechaza asignar taller a un usuario sin rol jefe_taller
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.jefes.store', $this->anio2026->id), [
            'taller_id' => $tallerElec->id,
            'usuario_id' => $oficinista->id,
            'fecha_inicio' => '2026-03-01',
        ])
        ->assertSessionHasErrors('usuario_id');

    // Asignacion inicial a jefe1
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.jefes.store', $this->anio2026->id), [
            'taller_id' => $tallerElec->id,
            'usuario_id' => $jefe1->id,
            'fecha_inicio' => '2026-03-01',
            'motivo' => 'Inicio del año escolar',
        ])
        ->assertRedirect();

    $primera = AsignacionJefeTaller::query()
        ->where('anio_escolar_id', $this->anio2026->id)
        ->where('taller_id', $tallerElec->id)
        ->firstOrFail();

    expect($primera->fecha_fin)->toBeNull()
        ->and(app(TalleresCatalogoService::class)->talleresDeJefe($jefe1->id, $this->anio2026->id))->toBe([$tallerElec->id]);

    // Reasignacion a mitad de anio a jefe2 -> cierra primera con fecha_fin y crea nueva vigente
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.jefes.store', $this->anio2026->id), [
            'taller_id' => $tallerElec->id,
            'usuario_id' => $jefe2->id,
            'fecha_inicio' => '2026-08-01',
            'motivo' => 'Reasignación del segundo semestre',
        ])
        ->assertRedirect();

    $primera->refresh();
    $segunda = AsignacionJefeTaller::query()
        ->where('anio_escolar_id', $this->anio2026->id)
        ->where('taller_id', $tallerElec->id)
        ->whereNull('fecha_fin')
        ->firstOrFail();

    expect($primera->fecha_fin?->toDateString())->toBe('2026-08-01')
        ->and($segunda->usuario_id)->toBe($jefe2->id)
        ->and(AsignacionJefeTaller::query()->where('anio_escolar_id', $this->anio2026->id)->where('taller_id', $tallerElec->id)->count())->toBe(2)
        ->and(app(TalleresCatalogoService::class)->talleresDeJefe($jefe1->id, $this->anio2026->id))->toBe([])
        ->and(app(TalleresCatalogoService::class)->talleresDeJefe($jefe2->id, $this->anio2026->id))->toBe([$tallerElec->id]);

    // En anio cerrado bloquea asignaciones con 403
    $anioCerrado = AnioEscolar::create([
        'anio' => 2024,
        'estado' => 'cerrado',
        'fecha_apertura' => '2024-03-01',
        'fecha_cierre' => '2024-12-20',
    ]);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.jefes.store', $anioCerrado->id), [
            'taller_id' => $tallerElec->id,
            'usuario_id' => $jefe2->id,
            'fecha_inicio' => '2024-03-01',
        ])
        ->assertForbidden();
});

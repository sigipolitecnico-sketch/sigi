<?php

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\AnioEscolarConsultaService;
use App\Modules\Administracion\Services\TalleresCatalogoConsultaService;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('resuelve AnioEscolarService y TalleresCatalogoService devolviendo estructura y talleres vigentes por Jefe', function () {
    $anioService = app(AnioEscolarService::class);
    $talleresService = app(TalleresCatalogoService::class);

    expect($anioService)->toBeInstanceOf(AnioEscolarConsultaService::class)
        ->and($talleresService)->toBeInstanceOf(TalleresCatalogoConsultaService::class);

    $anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $gradoPrimero = Grado::query()->where('numero', 1)->firstOrFail();

    Seccion::create([
        'anio_escolar_id' => $anioActivo->id,
        'grado_id' => $gradoPrimero->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    Seccion::create([
        'anio_escolar_id' => $anioActivo->id,
        'grado_id' => $gradoPrimero->id,
        'letra' => 'B',
        'activo' => false,
    ]);

    expect($anioService->anioActivo()['id'])->toBe($anioActivo->id)
        ->and($anioService->estaCerrado($anioActivo->id))->toBeFalse()
        ->and($anioService->seccionesDelAnio($anioActivo->id))->toHaveCount(1)
        ->and($anioService->seccionesDelAnio($anioActivo->id)[0]['letra'])->toBe('A');

    $fichaJefe = Personal::create(['nombres' => 'Raul', 'apellido_paterno' => 'Mendoza', 'dni' => '40112233']);
    $jefe = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'rmendoza',
        'password' => 'claveSegura123',
        'activo' => true,
    ]);
    $jefe->assignRole(Permisos::ROL_JEFE_TALLER);

    $tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();
    $tallerComp = Taller::query()->where('codigo', 'COMP')->firstOrFail();
    $tallerComp->update(['activo' => false]);

    AsignacionJefeTaller::create([
        'anio_escolar_id' => $anioActivo->id,
        'taller_id' => $tallerCarp->id,
        'usuario_id' => $jefe->id,
        'fecha_inicio' => '2026-03-01',
        'fecha_fin' => null,
    ]);

    // Asignacion ya cerrada: NO debe figurar como vigente
    AsignacionJefeTaller::create([
        'anio_escolar_id' => $anioActivo->id,
        'taller_id' => $tallerElec->id,
        'usuario_id' => $jefe->id,
        'fecha_inicio' => '2026-03-01',
        'fecha_fin' => '2026-06-30',
    ]);

    // Taller desactivado: NO debe figurar en talleres activos
    AsignacionJefeTaller::create([
        'anio_escolar_id' => $anioActivo->id,
        'taller_id' => $tallerComp->id,
        'usuario_id' => $jefe->id,
        'fecha_inicio' => '2026-03-01',
        'fecha_fin' => null,
    ]);

    expect($talleresService->talleresActivos())->toHaveCount(9)
        ->and($talleresService->talleresDeJefe($jefe->id, $anioActivo->id))->toBe([$tallerCarp->id]);
});

it('inactivar una ficha en Gestion de Personal ya no bloquea ninguna cuenta (las cuentas no dependen de Personal)', function () {
    $ficha = Personal::create([
        'nombres' => 'Patricia',
        'apellido_paterno' => 'Huaman',
        'dni' => '43219876',
        'cargo' => 'Oficinista',
        'activo' => true,
    ]);

    $cuenta = Usuario::create([
        'personal_id' => $ficha->id,
        'nombre_encargado' => 'Patricia Huaman',
        'usuario' => 'phuaman',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $cuenta->assignRole(Permisos::ROL_OFICINISTA);

    $admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->actingAs($admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.inactivar', $ficha->id), [
            'fecha_cese' => '2026-11-20',
            'motivo_inactivacion' => 'Fin de contrato temporal',
        ])
        ->assertRedirect();

    expect($ficha->fresh()->activo)->toBeFalse()
        ->and($cuenta->fresh()->bloqueado_en)->toBeNull();
});

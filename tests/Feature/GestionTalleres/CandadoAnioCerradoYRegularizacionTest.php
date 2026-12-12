<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $this->anioCerrado = AnioEscolar::create([
        'anio' => 2024,
        'estado' => 'cerrado',
        'fecha_apertura' => '2024-03-01',
        'fecha_cierre' => '2024-12-20',
    ]);

    $grado3 = Grado::query()->where('numero', 3)->firstOrFail();
    $this->sec3ACerrado = Seccion::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'grado_id' => $grado3->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();

    $fichaSub = Personal::create(['nombres' => 'Carmen', 'apellido_paterno' => 'Lozano', 'dni' => '40887766']);
    $this->subdirectora = Usuario::create([
        'personal_id' => $fichaSub->id,
        'usuario' => 'clozano',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->subdirectora->assignRole(Permisos::ROL_SUBDIRECTORA);

    $fichaJefe = Personal::create(['nombres' => 'Héctor', 'apellido_paterno' => 'Meza', 'dni' => '40998877']);
    $this->jefeCarp = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'hmeza',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->jefeCarp->assignRole(Permisos::ROL_JEFE_TALLER);

    AsignacionJefeTaller::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'taller_id' => $this->tallerCarp->id,
        'usuario_id' => $this->jefeCarp->id,
        'fecha_inicio' => '2024-03-01',
        'fecha_fin' => null,
    ]);

    $conceptoDeuda = ConceptoPago::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Materiales 2024',
        'monto' => 30.00,
        'orden' => 1,
        'activo' => true,
    ]);
    $conceptoYaPagado = ConceptoPago::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Mantenimiento 2024',
        'monto' => 15.00,
        'orden' => 2,
        'activo' => true,
    ]);

    $est = Estudiante::create([
        'apellido_paterno' => 'Aguilar',
        'nombres' => 'Sebastián',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioCerrado->id,
        'seccion_id' => $this->sec3ACerrado->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $ins = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioCerrado->id,
        'taller_id' => $this->tallerCarp->id,
        'origen' => 'primera_asignacion',
    ]);

    $this->pagoEnDeudaCerrado = PagoEstudiante::create([
        'inscripcion_id' => $ins->id,
        'concepto_pago_id' => $conceptoDeuda->id,
        'monto' => 30.00,
        'estado' => 'deuda',
    ]);

    $this->pagoYaRegistradoCerrado = PagoEstudiante::create([
        'inscripcion_id' => $ins->id,
        'concepto_pago_id' => $conceptoYaPagado->id,
        'monto' => 15.00,
        'estado' => 'pagado',
        'voucher_numero' => 'REC-2024-09',
        'voucher_fecha' => '2024-06-10',
        'monto_pagado' => 15.00,
    ]);
});

it('permite exclusivamente a la Subdirectora regularizar una deuda pendiente en anio cerrado y bloquea al Jefe de Taller', function () {
    // 1. Jefe de Taller intentando registrar pago en anio cerrado -> 403
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post(route('talleres.pagos.registrar', $this->pagoEnDeudaCerrado->id), [
            'voucher_numero' => 'TARDIO-01',
            'voucher_fecha' => '2026-02-10',
        ])
        ->assertForbidden();

    expect($this->pagoEnDeudaCerrado->fresh()->estado)->toBe('deuda');

    // 2. Subdirectora regularizando la deuda pendiente en anio cerrado -> OK con regularizado_en_anio_cerrado = true
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post(route('talleres.pagos.registrar', $this->pagoEnDeudaCerrado->id), [
            'voucher_numero' => 'REG-2024-88',
            'voucher_fecha' => '2026-02-14',
            'monto_pagado' => 30.00,
        ])
        ->assertRedirect();

    $this->pagoEnDeudaCerrado->refresh();
    expect($this->pagoEnDeudaCerrado->estado)->toBe('pagado')
        ->and($this->pagoEnDeudaCerrado->voucher_numero)->toBe('REG-2024-88')
        ->and($this->pagoEnDeudaCerrado->voucher_fecha?->toDateString())->toBe('2026-02-14')
        ->and($this->pagoEnDeudaCerrado->regularizado_en_anio_cerrado)->toBeTrue();
});

it('bloquea revertir o corregir pagos ya existentes en anio cerrado incluso para la Subdirectora y aun si la sesion apunta al anio activo', function () {
    // Sesion en anio cerrado: bloqueado por candado central anio.editable
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post(route('talleres.pagos.revertir', $this->pagoYaRegistradoCerrado->id), [
            'motivo' => 'Intento prohibido en año cerrado',
        ])
        ->assertForbidden();

    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->post(route('talleres.pagos.corregir', $this->pagoYaRegistradoCerrado->id), [
            'voucher_numero' => 'OTRO-99',
            'voucher_fecha' => '2024-06-11',
            'motivo' => 'Intento prohibido de reemplazo en año cerrado',
        ])
        ->assertForbidden();

    // Incluso si la sesion apunta al anio activo (2026), la Policy del modelo verifica el anio real del pago (2024 cerrado) y devuelve 403
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.pagos.revertir', $this->pagoYaRegistradoCerrado->id), [
            'motivo' => 'Intento cruzando sesión activa contra registro cerrado',
        ])
        ->assertForbidden();

    expect($this->pagoYaRegistradoCerrado->fresh()->estado)->toBe('pagado')
        ->and($this->pagoYaRegistradoCerrado->fresh()->voucher_numero)->toBe('REC-2024-09');
});

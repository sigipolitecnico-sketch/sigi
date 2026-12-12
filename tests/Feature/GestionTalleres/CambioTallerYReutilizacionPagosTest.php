<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\InscripcionTallerService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();
    $grado3 = Grado::query()->where('numero', 3)->firstOrFail();

    $this->sec2A = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'A', 'activo' => true]);
    $this->sec2B = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'B', 'activo' => true]);
    $this->sec3A = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado3->id, 'letra' => 'A', 'activo' => true]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $this->tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();

    $this->concCarp = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Carpintería',
        'monto' => 40.00,
        'orden' => 1,
        'activo' => true,
    ]);
    $this->concElec = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'nombre' => 'Cuota Electricidad',
        'monto' => 40.00,
        'orden' => 1,
        'activo' => true,
    ]);
});

it('cambia de taller con motivo obligatorio, sincroniza seccion en el mismo grado sin transferir cuotas automaticamente y reutiliza filas si retorna al taller previo en el mismo anio', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Flores',
        'nombres' => 'Mateo',
        'tipo_documento' => 'dni',
        'numero_documento' => '75334455',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);

    $ins = app(InscripcionTallerService::class)->asignarInicial([
        'anio_escolar_id' => $this->anioActivo->id,
        'estudiante_id' => $est->id,
        'taller_id' => $this->tallerCarp->id,
    ], $this->admin->id);

    $pagoCarp = PagoEstudiante::query()
        ->where('inscripcion_id', $ins->id)
        ->where('concepto_pago_id', $this->concCarp->id)
        ->firstOrFail();

    $pagoCarp->update([
        'estado' => 'pagado',
        'voucher_numero' => 'V-9001',
        'voucher_fecha' => '2026-03-10',
        'monto_pagado' => 40.00,
    ]);

    // 1. Exige motivo obligatorio
    $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.inscripciones.cambiar', $ins->id), [
            'taller_destino_id' => $this->tallerElec->id,
            'motivo' => '',
        ])
        ->assertSessionHasErrors('motivo');

    // 2. Rechaza cambio a seccion de otro grado (2do A -> 3ro A) via CambioSeccionService
    $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.inscripciones.cambiar', $ins->id), [
            'taller_destino_id' => $this->tallerElec->id,
            'seccion_destino_id' => $this->sec3A->id,
            'motivo' => 'Intento a otro grado',
        ])
        ->assertSessionHasErrors('seccion_id');

    expect($ins->fresh()->taller_id)->toBe($this->tallerCarp->id);

    // 3. Cambio valido Carpinteria (2do A) -> Electricidad (2do B) sin transferencia automatica de cuota
    $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.inscripciones.cambiar', $ins->id), [
            'taller_destino_id' => $this->tallerElec->id,
            'seccion_destino_id' => $this->sec2B->id,
            'fecha_cambio' => '2026-03-20',
            'motivo' => 'Autorización de Subdirección por cambio de especialidad',
            'transferencia_cuota' => true, // aunque se envie, nunca transfiere automaticamente
        ])
        ->assertRedirect();

    $ins->refresh();
    $mat->refresh();
    $pagoCarp->refresh();

    $pagoElec = PagoEstudiante::query()
        ->where('inscripcion_id', $ins->id)
        ->where('concepto_pago_id', $this->concElec->id)
        ->firstOrFail();

    $cambio1 = CambioTaller::query()->where('inscripcion_id', $ins->id)->firstOrFail();

    expect($ins->taller_id)->toBe($this->tallerElec->id)
        ->and($ins->origen)->toBe('cambio')
        ->and($mat->seccion_id)->toBe($this->sec2B->id)
        ->and($pagoCarp->estado)->toBe('pagado')
        ->and($pagoCarp->voucher_numero)->toBe('V-9001')
        ->and($pagoElec->estado)->toBe('deuda')
        ->and((bool) $cambio1->transferencia_cuota)->toBeFalse();

    // 4. Retorno en el MISMO anio escolar de Electricidad -> Carpinteria reutilizando la fila existente sin error de unicidad
    $pagoCarpIdOriginal = $pagoCarp->id;

    $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.inscripciones.cambiar', $ins->id), [
            'taller_destino_id' => $this->tallerCarp->id,
            'seccion_destino_id' => $this->sec2A->id,
            'fecha_cambio' => '2026-03-25',
            'motivo' => 'Retorno aprobado a Carpintería',
        ])
        ->assertRedirect();

    $ins->refresh();
    $pagoCarp->refresh();

    expect($ins->taller_id)->toBe($this->tallerCarp->id)
        ->and($mat->fresh()->seccion_id)->toBe($this->sec2A->id)
        ->and($pagoCarp->id)->toBe($pagoCarpIdOriginal)
        ->and($pagoCarp->estado)->toBe('pagado')
        ->and($pagoCarp->voucher_numero)->toBe('V-9001')
        ->and(PagoEstudiante::query()->where('inscripcion_id', $ins->id)->count())->toBe(2)
        ->and(CambioTaller::query()->where('inscripcion_id', $ins->id)->count())->toBe(2);
});

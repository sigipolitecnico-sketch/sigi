<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionTalleres\Jobs\SubirEvidenciaDriveJob;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia;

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

    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();
    $this->sec2AActivo = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado2->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->sec2ACerrado = Seccion::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'grado_id' => $grado2->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $this->tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();

    $fichaSub = Personal::create(['nombres' => 'Patricia', 'apellido_paterno' => 'Salas', 'dni' => '41223344']);
    $this->subdirectora = Usuario::create([
        'personal_id' => $fichaSub->id,
        'usuario' => 'psalas',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->subdirectora->assignRole(Permisos::ROL_SUBDIRECTORA);

    $fichaJefe = Personal::create(['nombres' => 'Ramiro', 'apellido_paterno' => 'Quispe', 'dni' => '42334455']);
    $this->jefeCarp = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'rquispe',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->jefeCarp->assignRole(Permisos::ROL_JEFE_TALLER);

    AsignacionJefeTaller::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'usuario_id' => $this->jefeCarp->id,
        'fecha_inicio' => '2026-03-01',
        'fecha_fin' => null,
    ]);
    AsignacionJefeTaller::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'taller_id' => $this->tallerCarp->id,
        'usuario_id' => $this->jefeCarp->id,
        'fecha_inicio' => '2024-03-01',
        'fecha_fin' => null,
    ]);
});

it('registra un pago parcial en estado parcial, figura en deudores y reportes con el saldo exacto faltante y al completarse pasa a pagado', function () {
    $concepto = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Materiales Carpintería',
        'monto' => 140.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Mamani',
        'apellido_materno' => 'Condori',
        'nombres' => 'Valeria',
        'tipo_documento' => 'dni',
        'numero_documento' => '76112233',
    ]);

    $matricula = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2AActivo->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);

    $inscripcion = InscripcionTaller::create([
        'matricula_id' => $matricula->id,
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'origen' => 'primera_asignacion',
    ]);

    $pago = PagoEstudiante::create([
        'inscripcion_id' => $inscripcion->id,
        'concepto_pago_id' => $concepto->id,
        'monto' => 140.00,
        'estado' => 'deuda',
    ]);

    // Rechaza monto_pagado = 0 (para volver a deuda existe revertirADeuda)
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.registrar', $pago->id), [
            'monto_pagado' => 0,
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('monto_pagado');

    // 1. Abona S/ 100 de una cuota de S/ 140 -> estado 'parcial' y saldo_pendiente = 40.00
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.registrar', $pago->id), [
            'monto_pagado' => 100.00,
            'voucher_numero' => 'B001-045',
        ])
        ->assertOk()
        ->assertJsonPath('pago.estado', 'parcial')
        ->assertJsonPath('pago.monto_pagado', 100)
        ->assertJsonPath('pago.saldo_pendiente', 40);

    $pago->refresh();
    expect($pago->estado)->toBe('parcial')
        ->and((float) $pago->monto_pagado)->toBe(100.0)
        ->and($pago->saldoPendiente())->toBe(40.0);

    // 2. Figura en la lista de deudores con monto_pendiente = 40.00 y monto_pagado = 100.00
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.deudores.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('GestionTalleres/Deudores/Index')
            ->where('totales.deudores', 1)
            ->where('totales.monto_pendiente', 40)
            ->where('deudores.0.estudiante_id', $estudiante->id)
            ->where('deudores.0.monto_pendiente', 40)
            ->where('deudores.0.conceptos_adeudados.0.estado', 'parcial')
            ->where('deudores.0.conceptos_adeudados.0.monto_pagado', 100)
            ->where('deudores.0.conceptos_adeudados.0.saldo_pendiente', 40)
        );

    // Tambien en metricas del taller: recaudado 100.00, 3 estados visuales (sin monto_pendiente / por cobrar) y filtro estado_pago = parcial
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.show', ['taller' => $this->tallerCarp->id, 'estado_pago' => 'parcial']))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('metricas.monto_recaudado', 100)
            ->where('metricas.con_pago', 1)
            ->where('metricas.pago_parcial', 1)
            ->missing('metricas.monto_pendiente')
            ->has('inscripciones', 1)
            ->where('inscripciones.0.estado_cuenta', 'pago_parcial')
            ->where('inscripciones.0.pagos.0.saldo_pendiente', 40)
        );

    // Ficha historica y PDF de deudores reflejan pagado 100.00 y deuda 40.00
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.estudiantes.historial', $estudiante->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ficha.totales.total_pagado', 100)
            ->where('ficha.totales.total_deuda', 40)
            ->where('ficha.periodos.0.pagos.0.estado', 'parcial')
            ->where('ficha.periodos.0.pagos.0.saldo_pendiente', 40)
        );

    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.deudores.exportar.pdf', ['anio_escolar_id' => $this->anioActivo->id]))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.deudores.exportar.excel', ['anio_escolar_id' => $this->anioActivo->id]))
        ->assertOk();

    $resumenWa = $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->getJson(route('talleres.whatsapp.resumen-historial', $estudiante->id))
        ->assertOk();

    expect((string) $resumenWa->json('texto'))
        ->toContain('Pago parcial · Abonó: S/ 100.00 · Falta: S/ 40.00');

    // Vista unificada de Registro Masivo + Lote PDF expone conceptos, inscripciones y saldos
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.modo-lote', $this->tallerCarp->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('GestionTalleres/ModoLote/Index')
            ->has('conceptos', 1)
            ->where('inscripciones.0.pagos.0.estado', 'parcial')
            ->where('inscripciones.0.pagos.0.saldo_pendiente', 40)
        );

    // 3. Completa el saldo restante (acumulado S/ 140.00) -> pasa a 'pagado' y desaparece de deudores
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.registrar', $pago->id), [
            'monto_pagado' => 140.00,
        ])
        ->assertOk()
        ->assertJsonPath('pago.estado', 'pagado')
        ->assertJsonPath('pago.monto_pagado', 140)
        ->assertJsonPath('pago.saldo_pendiente', 0)
        ->assertJsonPath('pago.voucher_numero', 'B001-045');

    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.deudores.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('totales.deudores', 0)
            ->where('totales.monto_pendiente', 0)
        );

    // 4. Si en corregir() se ajusta el monto a S/ 90.00, recalcula automaticamente a 'parcial' (faltando S/ 50)
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.corregir', $pago->id), [
            'monto_pagado' => 90.00,
            'nota' => 'Corrección de monto según recibo físico',
        ])
        ->assertOk()
        ->assertJsonPath('pago.estado', 'parcial')
        ->assertJsonPath('pago.saldo_pendiente', 50);
});

it('procesa registro masivo en lote para Subdirectora y Jefe de Taller en taller asignado y bloquea al Jefe en taller ajeno o anio cerrado', function () {
    $concCarp = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Carpintería 2026',
        'monto' => 120.00,
        'orden' => 1,
        'activo' => true,
    ]);
    $concElec = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'nombre' => 'Cuota Electricidad 2026',
        'monto' => 100.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $crearAlumnoPago = function (string $apellido, Taller $taller, ConceptoPago $concepto): PagoEstudiante {
        $est = Estudiante::create(['apellido_paterno' => $apellido, 'nombres' => 'Alumno']);
        $mat = Matricula::create([
            'estudiante_id' => $est->id,
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->sec2AActivo->id,
            'tipo' => 'nuevo',
            'estado' => 'matriculado',
        ]);
        $ins = InscripcionTaller::create([
            'matricula_id' => $mat->id,
            'estudiante_id' => $est->id,
            'anio_escolar_id' => $this->anioActivo->id,
            'taller_id' => $taller->id,
            'origen' => 'primera_asignacion',
        ]);

        return PagoEstudiante::create([
            'inscripcion_id' => $ins->id,
            'concepto_pago_id' => $concepto->id,
            'monto' => $concepto->monto,
            'estado' => 'deuda',
        ]);
    };

    $pagoCarp1 = $crearAlumnoPago('Rojas', $this->tallerCarp, $concCarp);
    $pagoCarp2 = $crearAlumnoPago('Vargas', $this->tallerCarp, $concCarp);
    $pagoCarpIntacto = $crearAlumnoPago('Medina', $this->tallerCarp, $concCarp);
    $pagoElec1 = $crearAlumnoPago('Castro', $this->tallerElec, $concElec);

    // 1. Jefe de Carpinteria guarda en lote en su taller asignado (uno completo y uno parcial); el 3ro queda intacto
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.lote', $this->tallerCarp->id), [
            'anio_escolar_id' => $this->anioActivo->id,
            'items' => [
                ['pago_id' => $pagoCarp1->id, 'monto_pagado' => 120.00],
                ['pago_id' => $pagoCarp2->id, 'monto_pagado' => 70.00, 'nota' => 'Primer abono'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('procesados', 2);

    expect($pagoCarp1->fresh()->estado)->toBe('pagado')
        ->and($pagoCarp2->fresh()->estado)->toBe('parcial')
        ->and($pagoCarp2->fresh()->saldoPendiente())->toBe(50.0)
        ->and($pagoCarpIntacto->fresh()->estado)->toBe('deuda');

    // 2. Jefe de Carpinteria bloqueado (403) en taller ajeno (Electricidad)
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.lote', $this->tallerElec->id), [
            'anio_escolar_id' => $this->anioActivo->id,
            'items' => [
                ['pago_id' => $pagoElec1->id, 'monto_pagado' => 100.00],
            ],
        ])
        ->assertForbidden();

    expect($pagoElec1->fresh()->estado)->toBe('deuda');

    // 3. Subdirectora guarda en lote en Electricidad sin restriccion
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.lote', $this->tallerElec->id), [
            'anio_escolar_id' => $this->anioActivo->id,
            'items' => [
                ['pago_id' => $pagoElec1->id, 'monto_pagado' => 100.00, 'voucher_numero' => 'EL-001'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('procesados', 1);

    expect($pagoElec1->fresh()->estado)->toBe('pagado');

    // 4. Jefe de Taller bloqueado (403) en lote cuando el anio escolar esta cerrado
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->postJson(route('talleres.pagos.lote', $this->tallerCarp->id), [
            'anio_escolar_id' => $this->anioCerrado->id,
            'items' => [
                ['pago_id' => $pagoCarpIntacto->id, 'monto_pagado' => 120.00],
            ],
        ])
        ->assertForbidden();
});

it('permite a la Subdirectora regularizar en anio cerrado cuotas en deuda y parcial pero bloquea estrictamente alterar cuotas ya pagadas', function () {
    $conceptoCerrado = ConceptoPago::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Anual 2024',
        'monto' => 100.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $crearPagoCerrado = function (string $apellido, string $estado, ?float $montoPagado = null, ?string $voucher = null) use ($conceptoCerrado): PagoEstudiante {
        $est = Estudiante::create(['apellido_paterno' => $apellido, 'nombres' => 'Cerrado']);
        $mat = Matricula::create([
            'estudiante_id' => $est->id,
            'anio_escolar_id' => $this->anioCerrado->id,
            'seccion_id' => $this->sec2ACerrado->id,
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

        return PagoEstudiante::create([
            'inscripcion_id' => $ins->id,
            'concepto_pago_id' => $conceptoCerrado->id,
            'monto' => 100.00,
            'estado' => $estado,
            'monto_pagado' => $montoPagado,
            'voucher_numero' => $voucher,
        ]);
    };

    $pagoDeuda = $crearPagoCerrado('Huamán', 'deuda');
    $pagoParcial = $crearPagoCerrado('Cáceres', 'parcial', 40.00, 'REC-2024-01');
    $pagoYaPagado = $crearPagoCerrado('Delgado', 'pagado', 100.00, 'REC-2024-99');

    // 1. Subdirectora regulariza en lote tanto 'deuda' como 'parcial' en anio cerrado -> OK con regularizado_en_anio_cerrado = true
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->postJson(route('talleres.pagos.lote', $this->tallerCarp->id), [
            'anio_escolar_id' => $this->anioCerrado->id,
            'items' => [
                ['pago_id' => $pagoDeuda->id, 'monto_pagado' => 60.00, 'voucher_fecha' => '2026-03-10'],
                ['pago_id' => $pagoParcial->id, 'monto_pagado' => 100.00, 'voucher_fecha' => '2026-03-10'],
            ],
        ])
        ->assertOk()
        ->assertJsonPath('procesados', 2);

    expect($pagoDeuda->fresh()->estado)->toBe('parcial')
        ->and($pagoDeuda->fresh()->regularizado_en_anio_cerrado)->toBeTrue()
        ->and($pagoDeuda->fresh()->saldoPendiente())->toBe(40.0)
        ->and($pagoParcial->fresh()->estado)->toBe('pagado')
        ->and($pagoParcial->fresh()->regularizado_en_anio_cerrado)->toBeTrue()
        ->and($pagoParcial->fresh()->saldoPendiente())->toBe(0.0);

    // 2. Bloqueo estricto (403) si en anio cerrado intenta tocar una cuota que YA estaba en 'pagado' (tanto en lote como individual)
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->postJson(route('talleres.pagos.lote', $this->tallerCarp->id), [
            'anio_escolar_id' => $this->anioCerrado->id,
            'items' => [
                ['pago_id' => $pagoYaPagado->id, 'monto_pagado' => 100.00, 'voucher_numero' => 'ALTERADO'],
            ],
        ])
        ->assertForbidden();

    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioCerrado->id,
        ])
        ->postJson(route('talleres.pagos.registrar', $pagoYaPagado->id), [
            'monto_pagado' => 100.00,
            'voucher_numero' => 'ALTERADO',
        ])
        ->assertForbidden();

    expect($pagoYaPagado->fresh()->voucher_numero)->toBe('REC-2024-99');
});

it('procesa lote con vouchers PDF individuales adjuntos (incluyendo cuotas ya pagadas sin archivo) y despacha SubirEvidenciaDriveJob', function () {
    Queue::fake();

    $concepto = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Materiales',
        'monto' => 80.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $crearPago = function (string $apellido, string $estado, ?float $montoPagado = null) use ($concepto): PagoEstudiante {
        $est = Estudiante::create(['apellido_paterno' => $apellido, 'nombres' => 'Voucher']);
        $mat = Matricula::create([
            'estudiante_id' => $est->id,
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->sec2AActivo->id,
            'tipo' => 'nuevo',
            'estado' => 'matriculado',
        ]);
        $ins = InscripcionTaller::create([
            'matricula_id' => $mat->id,
            'estudiante_id' => $est->id,
            'anio_escolar_id' => $this->anioActivo->id,
            'taller_id' => $this->tallerCarp->id,
            'origen' => 'primera_asignacion',
        ]);

        return PagoEstudiante::create([
            'inscripcion_id' => $ins->id,
            'concepto_pago_id' => $concepto->id,
            'monto' => 80.00,
            'estado' => $estado,
            'monto_pagado' => $montoPagado,
        ]);
    };

    // Un alumno ya marcado como pagado en la pestaña 1 (sin voucher) y otro con pago parcial (sin voucher)
    $pagoYaMarcado = $crearPago('Alarcón', 'pagado', 80.00);
    $pagoParcialSinVoucher = $crearPago('Benítez', 'parcial', 50.00);

    $hojaPdf1 = UploadedFile::fake()->create('escaneo_pag_1.pdf', 64, 'application/pdf');
    $hojaPdf2 = UploadedFile::fake()->create('escaneo_pag_2.pdf', 64, 'application/pdf');

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.pagos.lote', $this->tallerCarp->id), [
            'anio_escolar_id' => $this->anioActivo->id,
            'items' => [
                [
                    'pago_id' => $pagoYaMarcado->id,
                    'monto_pagado' => 80.00,
                    'voucher_numero' => 'V-101',
                    'evidencia' => $hojaPdf1,
                ],
                [
                    'pago_id' => $pagoParcialSinVoucher->id,
                    'monto_pagado' => 50.00,
                    'voucher_numero' => 'V-102',
                    'evidencia' => $hojaPdf2,
                ],
            ],
        ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('procesados', 2);

    $pagoYaMarcado->refresh();
    $pagoParcialSinVoucher->refresh();

    expect($pagoYaMarcado->estado)->toBe('pagado')
        ->and($pagoYaMarcado->evidencia_estado)->toBe('pendiente_subida')
        ->and($pagoYaMarcado->evidencia_temp_path)->not->toBeNull()
        ->and($pagoParcialSinVoucher->estado)->toBe('parcial')
        ->and($pagoParcialSinVoucher->saldoPendiente())->toBe(30.0)
        ->and($pagoParcialSinVoucher->evidencia_estado)->toBe('pendiente_subida')
        ->and($pagoParcialSinVoucher->evidencia_temp_path)->not->toBeNull();

    Queue::assertPushed(SubirEvidenciaDriveJob::class, 2);
    Queue::assertPushed(
        SubirEvidenciaDriveJob::class,
        fn (SubirEvidenciaDriveJob $job) => $job->pagoEstudianteId === $pagoYaMarcado->id,
    );
    Queue::assertPushed(
        SubirEvidenciaDriveJob::class,
        fn (SubirEvidenciaDriveJob $job) => $job->pagoEstudianteId === $pagoParcialSinVoucher->id,
    );
});

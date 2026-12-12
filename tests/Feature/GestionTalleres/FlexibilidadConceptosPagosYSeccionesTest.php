<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('permite crear conceptos de pago acotados por grado (ej. 1ro distinto a 5to) solo con monto obligatorio', function () {
    $anio = AnioEscolar::where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::where('numero', 1)->firstOrFail();
    $grado5 = Grado::where('numero', 5)->firstOrFail();
    $sec1A = Seccion::create(['anio_escolar_id' => $anio->id, 'grado_id' => $grado1->id, 'letra' => 'A']);
    $sec5A = Seccion::create(['anio_escolar_id' => $anio->id, 'grado_id' => $grado5->id, 'letra' => 'A']);
    $taller = Taller::firstOrCreate(['codigo' => 'MECA'], ['nombre' => 'Mecánica Automotriz', 'activo' => true]);

    $est1 = Estudiante::create(['nombres' => 'Ana', 'apellido_paterno' => 'Primero', 'activo' => true]);
    $mat1 = Matricula::create([
        'estudiante_id' => $est1->id,
        'anio_escolar_id' => $anio->id,
        'seccion_id' => $sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-01',
    ]);
    $ins1 = InscripcionTaller::create([
        'matricula_id' => $mat1->id,
        'estudiante_id' => $est1->id,
        'anio_escolar_id' => $anio->id,
        'taller_id' => $taller->id,
        'origen' => 'primera_asignacion',
        'fecha_asignacion' => '2026-03-02',
    ]);

    $est5 = Estudiante::create(['nombres' => 'Luis', 'apellido_paterno' => 'Quinto', 'activo' => true]);
    $mat5 = Matricula::create([
        'estudiante_id' => $est5->id,
        'anio_escolar_id' => $anio->id,
        'seccion_id' => $sec5A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-01',
    ]);
    $ins5 = InscripcionTaller::create([
        'matricula_id' => $mat5->id,
        'estudiante_id' => $est5->id,
        'anio_escolar_id' => $anio->id,
        'taller_id' => $taller->id,
        'origen' => 'heredado',
        'fecha_asignacion' => '2026-03-02',
    ]);

    $subdirectora = Usuario::where('usuario', 'admin')->firstOrFail();

    // Crear concepto solo para 1ro (sin enviar nombre: solo monto obligatorio)
    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->post(route('talleres.conceptos.store'), [
            'anio_escolar_id' => $anio->id,
            'taller_id' => $taller->id,
            'monto' => 120,
            'grado_ids' => [$grado1->id],
        ])
        ->assertRedirect();

    // Crear concepto solo para 5to con monto distinto
    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->post(route('talleres.conceptos.store'), [
            'anio_escolar_id' => $anio->id,
            'taller_id' => $taller->id,
            'nombre' => 'Cuota 5to',
            'monto' => 210,
            'grado_ids' => [$grado5->id],
        ])
        ->assertRedirect();

    expect(PagoEstudiante::where('inscripcion_id', $ins1->id)->count())->toBe(1);
    expect((float) PagoEstudiante::where('inscripcion_id', $ins1->id)->firstOrFail()->monto)->toBe(120.0);

    expect(PagoEstudiante::where('inscripcion_id', $ins5->id)->count())->toBe(1);
    expect((float) PagoEstudiante::where('inscripcion_id', $ins5->id)->firstOrFail()->monto)->toBe(210.0);
});

it('permite registrar y corregir/adjuntar voucher con solo el monto obligatorio y ver historial en pantalla', function () {
    Storage::fake('local');

    $anio = AnioEscolar::where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::where('numero', 1)->firstOrFail();
    $sec1A = Seccion::create(['anio_escolar_id' => $anio->id, 'grado_id' => $grado1->id, 'letra' => 'A']);
    $taller = Taller::firstOrCreate(['codigo' => 'ELEC'], ['nombre' => 'Electricidad', 'activo' => true]);

    $est = Estudiante::create(['nombres' => 'Rosa', 'apellido_paterno' => 'Paredes', 'activo' => true]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $anio->id,
        'seccion_id' => $sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-01',
    ]);
    $ins = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $anio->id,
        'taller_id' => $taller->id,
        'origen' => 'primera_asignacion',
        'fecha_asignacion' => '2026-03-02',
    ]);
    $concepto = ConceptoPago::create([
        'anio_escolar_id' => $anio->id,
        'taller_id' => $taller->id,
        'nombre' => 'Cuota Anual',
        'monto' => 150.00,
        'orden' => 1,
        'activo' => true,
    ]);
    $pago = PagoEstudiante::create([
        'inscripcion_id' => $ins->id,
        'concepto_pago_id' => $concepto->id,
        'monto' => 150.00,
        'estado' => 'deuda',
    ]);

    $subdirectora = Usuario::where('usuario', 'admin')->firstOrFail();

    // 1. Marcar como pagado enviando SOLO monto_pagado (sin numero, sin fecha, sin archivo)
    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->postJson(route('talleres.pagos.registrar', $pago->id), [
            'monto_pagado' => 150,
        ])
        ->assertOk();

    $pago->refresh();
    expect($pago->estado)->toBe('pagado');
    expect($pago->voucher_numero)->toBeNull();
    expect($pago->voucher_fecha)->toBeNull();

    // 2. Luego adjuntar voucher PDF al pago YA pagado sin exigir motivo obligatorio
    $archivoPdf = UploadedFile::fake()->create('voucher_rosa.pdf', 32, 'application/pdf');
    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->postJson(route('talleres.pagos.corregir', $pago->id), [
            'monto_pagado' => 150,
            'evidencia' => $archivoPdf,
        ])
        ->assertOk();

    $pago->refresh();
    expect($pago->evidencia_nombre)->toBe('voucher_rosa.pdf');

    // 3. Consultar pantalla principal con buscador en vivo, secciones dedicadas e historial en pantalla
    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->get(route('talleres.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('GestionTalleres/Index')
            ->has('buscadorEstudiantes', 1)
            ->where('buscadorEstudiantes.0.estudiante_id', $est->id)
        );

    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->get(route('talleres.cambios.index'))
        ->assertOk();

    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->get(route('talleres.conceptos.index'))
        ->assertOk();

    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->get(route('talleres.modulos.index'))
        ->assertOk();

    $this->actingAs($subdirectora)
        ->withSession(['rol_activo' => 'subdirectora_talleres', 'anio_escolar_id' => $anio->id])
        ->get(route('talleres.estudiantes.historial', $est->id))
        ->assertOk();
});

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
use App\Modules\GestionTalleres\Models\DevolucionPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->sec1A = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();

    $fichaJefe = Personal::create(['nombres' => 'Julio', 'apellido_paterno' => 'Paredes', 'dni' => '45123456']);
    $this->jefeCarp = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'jparedes',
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

    $this->concepto = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Materiales',
        'monto' => 50.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $est = Estudiante::create([
        'apellido_paterno' => 'Chávez',
        'nombres' => 'Lucía',
        'tipo_documento' => 'dni',
        'numero_documento' => '74889900',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $this->inscripcion = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'origen' => 'primera_asignacion',
    ]);
    $this->pago = PagoEstudiante::create([
        'inscripcion_id' => $this->inscripcion->id,
        'concepto_pago_id' => $this->concepto->id,
        'monto' => 50.00,
        'monto_pagado' => 50.00,
        'estado' => 'pagado',
        'voucher_fecha' => '2026-04-10',
        'voucher_numero' => 'V-100',
    ]);

    $fichaSub = Personal::create(['nombres' => 'Rosa', 'apellido_paterno' => 'Mendoza', 'dni' => '45999888']);
    $this->subdirectora = Usuario::create([
        'personal_id' => $fichaSub->id,
        'usuario' => 'rmendoza',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->subdirectora->assignRole(Permisos::ROL_SUBDIRECTORA);
});

function datosDevolucion(array $extra = []): array
{
    return array_merge(['monto' => '20.00', 'fecha' => '2026-05-02', 'motivo' => 'Pagó dos veces', 'sigue_debiendo' => '1'], $extra);
}

it('la Subdirectora registra una devolucion parcial y si sigue debiendo la cuota vuelve a quedar con saldo', function () {
    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion())
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->pago->refresh();
    expect($this->pago->estado)->toBe('parcial')
        ->and((float) $this->pago->monto_pagado)->toBe(30.0)
        ->and((float) $this->pago->monto)->toBe(50.0);

    $dev = DevolucionPago::query()->sole();
    expect((float) $dev->monto)->toBe(20.0)
        ->and($dev->sigue_debiendo)->toBeTrue()
        ->and($dev->registrado_por)->toBe($this->subdirectora->id);

    expect(DB::table('audit_log')->where('accion', 'registrar_devolucion_pago')->where('motivo', 'Pagó dos veces')->exists())->toBeTrue();
});

it('si la cuota queda cerrada tras devolver todo, el alumno no queda debiendo y lo devuelto deja de contar como pagado', function () {
    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion(['monto' => '50.00', 'sigue_debiendo' => '0', 'motivo' => 'Se retiró del colegio']))
        ->assertSessionHasNoErrors();

    $this->pago->refresh();
    expect($this->pago->estado)->toBe('pagado')
        ->and((float) $this->pago->monto)->toBe(0.0)
        ->and((float) $this->pago->monto_pagado)->toBe(0.0);
    expect(DevolucionPago::query()->sole()->sigue_debiendo)->toBeFalse();
});

it('la devolucion aparece en el historial del alumno como linea aparte', function () {
    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion());

    $this->actingAs($this->subdirectora)
        ->get(route('talleres.estudiantes.historial', $this->inscripcion->estudiante_id))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('ficha.periodos.0.pagos.0.devoluciones.0.monto', 20)
            ->where('ficha.periodos.0.pagos.0.devoluciones.0.motivo', 'Pagó dos veces')
            ->where('ficha.periodos.0.pagos.0.devoluciones.0.sigue_debiendo', true));
});

it('el Jefe de Taller no puede registrar devoluciones', function () {
    $this->actingAs($this->jefeCarp)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion())
        ->assertForbidden();

    expect(DevolucionPago::query()->count())->toBe(0);
    expect($this->pago->refresh()->estado)->toBe('pagado');
});

it('exige motivo, la decision de si sigue debiendo y no permite devolver mas de lo pagado', function () {
    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion(['motivo' => '', 'sigue_debiendo' => '']))
        ->assertSessionHasErrors(['motivo', 'sigue_debiendo']);

    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion(['monto' => '80.00']))
        ->assertSessionHasErrors(['monto']);

    expect(DevolucionPago::query()->count())->toBe(0);
});

it('no permite devolver una cuota que sigue en deuda', function () {
    $this->pago->update(['estado' => 'deuda', 'monto_pagado' => null, 'voucher_fecha' => null, 'voucher_numero' => null]);

    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion())
        ->assertForbidden();
});

it('guarda la constancia en el servidor si Drive no esta configurado y se puede ver desde el historial', function () {
    config(['services.google_drive.client_id' => null, 'services.google_drive.refresh_token' => null]);

    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion([
            'constancia' => UploadedFile::fake()->create('constancia.pdf', 20, 'application/pdf'),
        ]))
        ->assertSessionHasNoErrors();

    $dev = DevolucionPago::query()->sole();
    expect($dev->constancia_ubicacion)->toStartWith('local:2026/Devoluciones/')
        ->and($dev->constancia_ubicacion)->toContain('Devolución - S 20.00 - 02-05-2026.pdf');

    $this->actingAs($this->subdirectora)
        ->get(route('talleres.devoluciones.constancia', $dev->id))
        ->assertOk();
});

it('las devoluciones no se pueden borrar ni modificar en la base de datos', function () {
    $this->actingAs($this->subdirectora)
        ->post(route('talleres.pagos.devolucion', $this->pago->id), datosDevolucion());
    $id = DevolucionPago::query()->sole()->id;

    expect(fn () => DB::table('devoluciones_pago')->where('id', $id)->delete())->toThrow(Exception::class);
    expect(fn () => DB::table('devoluciones_pago')->where('id', $id)->update(['monto' => 1]))->toThrow(Exception::class);
});

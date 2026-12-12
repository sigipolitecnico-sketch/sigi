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
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $this->grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->sec1A = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $this->grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $this->tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();

    $fichaSub = Personal::create(['nombres' => 'Elena', 'apellido_paterno' => 'Vargas', 'dni' => '41001100']);
    $this->subdirectora = Usuario::create([
        'personal_id' => $fichaSub->id,
        'usuario' => 'evargas',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->subdirectora->assignRole(Permisos::ROL_SUBDIRECTORA);

    $fichaJefe = Personal::create(['nombres' => 'Marcos', 'apellido_paterno' => 'Salas', 'dni' => '42002200']);
    $this->jefeCarp = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'msalas',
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
});

it('permite gestionar Conceptos de Pago y Modulos Formativos exclusivamente a la Subdirectora y bloquea con 403 al Jefe de Taller', function () {
    // Subdirectora crea concepto y modulo formativo
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.conceptos.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'taller_id' => $this->tallerCarp->id,
            'nombre' => 'Cuota Materiales Carpintería',
            'monto' => 50.00,
            'orden' => 1,
            'activo' => true,
        ])
        ->assertRedirect();

    $concepto = ConceptoPago::query()->firstOrFail();
    expect((float) $concepto->monto)->toBe(50.00);

    $nombreModuloLargo = 'Mantenimiento preventivo y correctivo de dispositivos de protección en instalaciones eléctricas y de artefactos electrodomésticos resistivos con la elaboración de planos y presupuestos técnicos';

    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.modulos.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'taller_id' => $this->tallerCarp->id,
            'grado_id' => $this->grado1->id,
            'nombre' => $nombreModuloLargo,
            'descripcion' => 'Trazado y aserrado manual',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $modulo = ModuloFormativo::query()->firstOrFail();
    expect($modulo->nombre)->toBe($nombreModuloLargo);

    // Si supera los 500 caracteres devuelve mensaje claro en español (nunca validation.max.string)
    $this->actingAs($this->subdirectora)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->put(route('talleres.modulos.update', $modulo), [
            'grado_id' => $this->grado1->id,
            'nombre' => str_repeat('A', 501),
            'activo' => true,
        ])
        ->assertSessionHasErrors([
            'nombre' => 'La denominación del módulo formativo no debe superar los 500 caracteres.',
        ]);

    // Jefe de Taller intenta crear/editar conceptos o modulos formativos -> 403
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.conceptos.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'taller_id' => $this->tallerCarp->id,
            'nombre' => 'Cuota No Autorizada',
            'monto' => 15.00,
        ])
        ->assertForbidden();

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->put(route('talleres.conceptos.update', $concepto->id), [
            'nombre' => 'Cuota Alterada',
            'monto' => 10.00,
        ])
        ->assertForbidden();

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->put(route('talleres.modulos.update', $modulo->id), [
            'grado_id' => $this->grado1->id,
            'nombre' => 'Intento no autorizado',
        ])
        ->assertForbidden();

    expect((float) $concepto->fresh()->monto)->toBe(50.00);
});

it('restringe al Jefe de Taller unicamente a sus talleres vigentes asignados y bloquea acceso a otros talleres y reportes globales', function () {
    // Puede ver su taller asignado (Carpinteria)
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.show', $this->tallerCarp->id))
        ->assertOk();

    // Prohibido ver otro taller no asignado (Electricidad)
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.show', $this->tallerElec->id))
        ->assertForbidden();

    // Prohibido cobrar un pago perteneciente a un taller ajeno
    $conceptoElec = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'nombre' => 'Cuota Electricidad',
        'monto' => 40.00,
        'orden' => 1,
        'activo' => true,
    ]);
    $est = Estudiante::create([
        'apellido_paterno' => 'Rojas',
        'nombres' => 'Luis',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $insElec = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'primera_asignacion',
        'asignado_por' => $this->subdirectora->id,
    ]);
    $pagoElec = $insElec->pagos()->create([
        'concepto_pago_id' => $conceptoElec->id,
        'monto' => 40.00,
        'estado' => 'deuda',
    ]);

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.pagos.registrar', $pagoElec->id), [
            'voucher_numero' => '001122',
            'voucher_fecha' => '2026-04-10',
        ])
        ->assertForbidden();

    // Prohibido entrar a lista global de deudores o asignacion inicial
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.deudores.index'))
        ->assertForbidden();

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.asignacion.index'))
        ->assertForbidden();
});

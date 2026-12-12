<?php

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::where('usuario', 'admin')->firstOrFail();
});

it('inactiva una ficha con fecha_cese y motivo registrando auditoria y permite reactivarla', function () {
    $persona = Personal::create([
        'nombres' => 'Ricardo',
        'apellido_paterno' => 'Salazar',
        'dni' => '42223333',
        'cargo' => 'Jefe de Taller',
        'activo' => true,
    ]);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->from(route('personal.index'))
        ->post(route('personal.inactivar', $persona->id), [
            'fecha_cese' => '2026-11-20',
            'motivo_inactivacion' => 'Término de contrato y entrega de cargo',
        ])
        ->assertRedirect(route('personal.index'));

    $persona->refresh();
    expect($persona->activo)->toBeFalse()
        ->and($persona->fecha_cese?->toDateString())->toBe('2026-11-20')
        ->and($persona->motivo_inactivacion)->toBe('Término de contrato y entrega de cargo');

    expect(
        DB::table('audit_log')
            ->where('accion', 'inactivar_personal')
            ->where('tabla', 'personal')
            ->where('registro_id', (string) $persona->id)
            ->where('motivo', 'Término de contrato y entrega de cargo')
            ->exists()
    )->toBeTrue();

    // Reactivacion sin borrado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->from(route('personal.index'))
        ->post(route('personal.reactivar', $persona->id), [
            'motivo' => 'Renovación de contrato por resolución UGEL',
        ])
        ->assertRedirect(route('personal.index'));

    $persona->refresh();
    expect($persona->activo)->toBeTrue()
        ->and($persona->fecha_cese)->toBeNull()
        ->and($persona->motivo_inactivacion)->toBeNull();
});

it('deniega acceso a GestionPersonal cuando el rol_activo no tiene permisos personal.*, incluso para el Administrador (Personal es de la Oficinista)', function () {
    $persona = Personal::create([
        'nombres' => 'Silvia',
        'apellido_paterno' => 'Medina',
        'dni' => '46667777',
    ]);

    $rolesSinPersonal = [
        Permisos::ROL_ADMIN,
        Permisos::ROL_SUBDIRECTORA,
        Permisos::ROL_JEFE_TALLER,
    ];

    foreach ($rolesSinPersonal as $rolActivo) {
        $sesion = ['rol_activo' => $rolActivo];

        $this->actingAs($this->admin)->withSession($sesion)->get(route('personal.index'))->assertForbidden();
        $this->actingAs($this->admin)->withSession($sesion)->get(route('personal.create'))->assertForbidden();
        $this->actingAs($this->admin)->withSession($sesion)->post(route('personal.store'), [
            'apellido_paterno' => 'Intento',
            'nombres' => 'Bloqueado',
        ])->assertForbidden();
        $this->actingAs($this->admin)->withSession($sesion)->get(route('personal.edit', $persona->id))->assertForbidden();
        $this->actingAs($this->admin)->withSession($sesion)->put(route('personal.update', $persona->id), [
            'apellido_paterno' => 'Medina',
            'nombres' => 'Silvia',
        ])->assertForbidden();
        $this->actingAs($this->admin)->withSession($sesion)->post(route('personal.inactivar', $persona->id), [
            'fecha_cese' => '2026-11-20',
        ])->assertForbidden();
        $this->actingAs($this->admin)->withSession($sesion)->get(route('personal.importar.index'))->assertForbidden();
    }
});

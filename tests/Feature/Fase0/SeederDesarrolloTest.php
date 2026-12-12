<?php

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('crea admin/admin con los 5 roles', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = Usuario::where('usuario', 'admin')->firstOrFail();

    expect(Hash::check('admin', $admin->password))->toBeTrue()
        ->and($admin->roles->pluck('name')->sort()->values()->all())
        ->toEqual(collect(array_keys(Permisos::ROLES))->sort()->values()->all());
});

it('separa permisos entre Subdirectora y Jefe de Taller incluyendo anio cerrado', function () {
    $this->seed(DatabaseSeeder::class);

    $jefe = Role::findByName(Permisos::ROL_JEFE_TALLER);
    $sub = Role::findByName(Permisos::ROL_SUBDIRECTORA);

    expect($jefe->hasPermissionTo('talleres.conceptos.gestionar'))->toBeFalse()
        ->and($jefe->hasPermissionTo('talleres.pagos.regularizar_cerrado'))->toBeFalse()
        ->and($sub->hasPermissionTo('talleres.conceptos.gestionar'))->toBeTrue()
        ->and($sub->hasPermissionTo('talleres.pagos.regularizar_cerrado'))->toBeTrue();
});

it('evalua permisos solo contra el rol_activo de la sesion aunque el usuario tenga varios roles', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = Usuario::where('usuario', 'admin')->firstOrFail();

    // Sin rol_activo en sesion y teniendo 5 roles, no concede permisos ambiguos
    session()->forget('rol_activo');
    expect($admin->can('matricula.crear'))->toBeFalse();

    // Con rol_activo = oficinista, solo tiene permisos de oficinista
    session(['rol_activo' => Permisos::ROL_OFICINISTA]);
    expect($admin->can('matricula.crear'))->toBeTrue()
        ->and($admin->can('administracion.usuarios.gestionar'))->toBeFalse()
        ->and($admin->can('talleres.conceptos.gestionar'))->toBeFalse();

    // Cambiando rol_activo a subdirectora_talleres sin cerrar sesion
    session(['rol_activo' => Permisos::ROL_SUBDIRECTORA]);
    expect($admin->can('talleres.conceptos.gestionar'))->toBeTrue()
        ->and($admin->can('matricula.crear'))->toBeFalse();
});

it('acepta documentos extranjeros en estudiantes', function () {
    $base = ['apellido_paterno' => 'X', 'nombres' => 'Y'];
    DB::table('estudiantes')->insert($base + ['tipo_documento' => 'pasaporte', 'numero_documento' => 'AB123456']);
    DB::table('estudiantes')->insert($base + ['tipo_documento' => 'ce', 'numero_documento' => '001234567']);

    expect(DB::table('estudiantes')->count())->toBe(2);
});

it('rechaza DNI con letras en estudiantes', function () {
    expect(fn () => DB::table('estudiantes')->insert([
        'apellido_paterno' => 'X',
        'nombres' => 'Y',
        'tipo_documento' => 'dni',
        'numero_documento' => 'ABC12345',
    ]))->toThrow(QueryException::class);
});

it('rechaza numero_documento sin tipo_documento en estudiantes', function () {
    expect(fn () => DB::table('estudiantes')->insert([
        'apellido_paterno' => 'X',
        'nombres' => 'Y',
        'numero_documento' => '12345678',
    ]))->toThrow(QueryException::class);
});

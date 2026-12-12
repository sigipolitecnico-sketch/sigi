<?php

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('SIGI ya no tiene el rol auxiliar_bienes ni permisos de bienes ni supervision de bienes del Jefe de Taller', function () {
    expect(array_keys(Permisos::ROLES))->not->toContain('auxiliar_bienes')
        ->and(DB::table('roles')->where('name', 'auxiliar_bienes')->exists())->toBeFalse()
        ->and(DB::table('permissions')->where('name', 'like', 'bienes.%')->exists())->toBeFalse()
        ->and(Permisos::todosLosPermisos())->not->toContain('talleres.bienes.supervisar');
});

it('ya no existen rutas de Bienes ni de Supervision de Bienes en SIGI', function () {
    $admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();

    expect(Route::has('bienes.index'))->toBeFalse()
        ->and(Route::has('talleres.supervision-bienes.index'))->toBeFalse();

    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER])
        ->get('/talleres/supervision-bienes')->assertNotFound();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get('/bienes')->assertNotFound();
});

<?php

use App\Modules\Administracion\Models\HistorialRolUsuario;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

uses(RefreshDatabase::class);

it('crea el primer Administrador real sin ficha de Personal mediante sigi:crear-administrador incluso sobre base limpia', function () {
    $this->artisan('sigi:crear-administrador', [
        '--nombre' => 'Víctor Hugo Loayza Delgado',
        '--usuario' => 'vloayza',
        '--password' => 'PoliSegura2026!',
    ])->assertSuccessful();

    $creado = Usuario::query()->where('usuario', 'vloayza')->firstOrFail();

    expect(Hash::check('PoliSegura2026!', $creado->password))->toBeTrue()
        ->and($creado->nombre_encargado)->toBe('Víctor Hugo Loayza Delgado')
        ->and($creado->personal_id)->toBeNull()
        ->and(DB::table('personal')->count())->toBe(0)
        ->and($creado->hasRole(Permisos::ROL_ADMIN))->toBeTrue()
        ->and(
            HistorialRolUsuario::query()
                ->where('usuario_id', $creado->id)
                ->where('rol', Permisos::ROL_ADMIN)
                ->whereNull('fecha_fin')
                ->exists()
        )->toBeTrue();

    // Compatibilidad con el instalador antiguo (--nombres + --apellido-paterno)
    $this->artisan('sigi:crear-administrador', [
        '--nombres' => 'Ana',
        '--apellido-paterno' => 'Torres',
        '--usuario' => 'atorres',
        '--password' => 'PoliSegura2026!',
    ])->assertSuccessful();
    expect(Usuario::query()->where('usuario', 'atorres')->value('nombre_encargado'))->toBe('Ana Torres');

    // Rechaza duplicar el mismo usuario
    $this->artisan('sigi:crear-administrador', [
        '--nombre' => 'Otra persona',
        '--usuario' => 'vloayza',
        '--password' => 'PoliSegura2026!',
    ])->assertFailed();
});

<?php

use App\Modules\Administracion\Contracts\PreparacionAnioEscolarService;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

it('prepara el año escolar con grados, talleres y secciones sin duplicar al repetirse', function () {
    $servicio = app(PreparacionAnioEscolarService::class);

    $r = $servicio->preparar(2030, ['a', 'B', ' c ', 'B', '9']);

    expect($r['anio'])->toBe(2030)
        ->and($r['secciones_por_grado'])->toBe(3)
        ->and(AnioEscolar::query()->find($r['id'])->estado)->toBe('activo')
        ->and(Grado::query()->count())->toBe(5)
        ->and(Taller::query()->count())->toBeGreaterThan(0)
        ->and(Seccion::query()->where('anio_escolar_id', $r['id'])->count())->toBe(15);

    $servicio->preparar(2030, ['A', 'B', 'C']);
    expect(AnioEscolar::query()->where('anio', 2030)->count())->toBe(1)
        ->and(Seccion::query()->where('anio_escolar_id', $r['id'])->count())->toBe(15);
});

it('se niega a preparar un año si ya existe otro año activo', function () {
    AnioEscolar::create(['anio' => 2029, 'estado' => 'activo', 'fecha_apertura' => '2029-03-01']);

    expect(fn () => app(PreparacionAnioEscolarService::class)->preparar(2030, ['A']))
        ->toThrow(ValidationException::class, 'Ya existe otro año activo (2029)');
});

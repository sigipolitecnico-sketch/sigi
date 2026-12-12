<?php

use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Services\PersonalConsultaService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('resuelve PersonalLookupService desde el contenedor y busca por DNI, apellidos o nombres filtrando activos', function () {
    $servicio = app(PersonalLookupService::class);
    expect($servicio)->toBeInstanceOf(PersonalConsultaService::class);

    $activoConDni = Personal::create([
        'nombres' => 'Jorge Luis',
        'apellido_paterno' => 'Quispe',
        'apellido_materno' => 'Mamani',
        'dni' => '41258963',
        'cargo' => 'Docente',
        'activo' => true,
    ]);

    $activoSinDni = Personal::create([
        'nombres' => 'Elena Rosa',
        'apellido_paterno' => 'Valdivia',
        'apellido_materno' => null,
        'dni' => null,
        'cargo' => 'Auxiliar de Educación',
        'activo' => true,
    ]);

    $inactivo = Personal::create([
        'nombres' => 'Mario',
        'apellido_paterno' => 'Quispe',
        'apellido_materno' => 'Zeballos',
        'dni' => '29874561',
        'cargo' => 'Administrativo',
        'activo' => false,
        'fecha_cese' => '2025-12-31',
    ]);

    // Solo activos por defecto
    $porApellido = $servicio->buscar('Quispe');
    expect($porApellido)->toHaveCount(1)
        ->and($porApellido[0])->toMatchArray([
            'id' => $activoConDni->id,
            'nombre_completo' => 'Quispe Mamani, Jorge Luis',
            'dni' => '41258963',
            'cargo' => 'Docente',
            'activo' => true,
        ]);

    // Incluyendo inactivos cuando se solicita explicitamente
    $todosQuispe = $servicio->buscar('Quispe', soloActivos: false);
    expect($todosQuispe)->toHaveCount(2);

    // Busqueda por DNI exacto o parcial
    $porDni = $servicio->buscar('412589');
    expect($porDni)->toHaveCount(1)
        ->and($porDni[0]['id'])->toBe($activoConDni->id);

    // Busqueda de trabajador sin DNI ni apellido materno
    $porNombreCompuesto = $servicio->buscar('Valdivia Elena');
    expect($porNombreCompuesto)->toHaveCount(1)
        ->and($porNombreCompuesto[0])->toMatchArray([
            'id' => $activoSinDni->id,
            'nombre_completo' => 'Valdivia, Elena Rosa',
            'dni' => null,
        ]);

    // Verificacion de existencia y vigencia
    expect($servicio->existe($activoConDni->id))->toBeTrue()
        ->and($servicio->estaActivo($activoConDni->id))->toBeTrue()
        ->and($servicio->existe($inactivo->id))->toBeTrue()
        ->and($servicio->estaActivo($inactivo->id))->toBeFalse()
        ->and($servicio->existe(999999))->toBeFalse()
        ->and($servicio->estaActivo(999999))->toBeFalse();
});

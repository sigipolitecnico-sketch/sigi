<?php

use App\Modules\GestionTalleres\Support\EspecialidadesSiagie;

it('reconoce las especialidades del SIAGIE aunque el taller tenga el nombre que usa el colegio', function () {
    $talleres = [
        ['id' => 1, 'codigo' => 'EBIN', 'nombre' => 'Electrónica'],
        ['id' => 2, 'codigo' => 'CUCA', 'nombre' => 'Industria del Calzado'],
        ['id' => 3, 'codigo' => 'MPRO', 'nombre' => 'Mecánica Producción'],
    ];

    expect(EspecialidadesSiagie::buscar('ELECTRÓNICA BÁSICA INDUSTRIAL', $talleres)['id'])->toBe(1)
        ->and(EspecialidadesSiagie::buscar('CUERO Y CALZADO', $talleres)['id'])->toBe(2)
        ->and(EspecialidadesSiagie::buscar('MECÁNICA DE PRODUCCIÓN', $talleres)['id'])->toBe(3)
        // también por el nombre visible o el código
        ->and(EspecialidadesSiagie::buscar('industria del calzado', $talleres)['id'])->toBe(2)
        ->and(EspecialidadesSiagie::buscar('EBIN', $talleres)['id'])->toBe(1)
        ->and(EspecialidadesSiagie::buscar('Taller inexistente', $talleres))->toBeNull();
});

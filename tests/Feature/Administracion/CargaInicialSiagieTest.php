<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function reporteSiagieSeccion(string $carpeta, string $archivo, string $grado, string $letra, array $alumnos): void
{
    $filas = [
        ['', '', '', '', '', '', '', '', '', '', '', '', 'FECHA DE EMISIÓN', 'HORA'],
        ['Estudiantes por grado, sección y especialidad ocupacional - 2026', '', '', '', '', '', '', '', '', '', '', '', '20/10/2026', '10:48:05'],
        [],
        [],
        ['', 'CÓDIGO MODULAR', 'INSTITUCIÓN EDUCATIVA', 'MODALIDAD', 'GRADO', 'NIVEL', 'TURNO', 'SECCIÓN'],
        ['', '0636019-0', 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA', 'Educación Básica Regular', $grado, 'Secundaria', 'MAÑANA', $letra],
        [],
        ['ÍTEM', 'ESTUDIANTE', '', '', '', '', '', '', '', '', '', '', 'ESPECIALIDAD OCUPACIONAL', 'MÓDULO FORMATIVO'],
        ['', 'TIPO DE DOCUMENTO', 'NÚMERO DE DOCUMENTO', 'VALIDADO CON RENIEC', 'CÓDIGO DEL ESTUDIANTE', 'APELLIDO PATERNO', 'APELLIDO MATERNO', 'NOMBRES', 'SEXO', 'FECHA DE NACIMIENTO', 'EDAD (AL 31 DE MARZO)', 'ESTADO DE MATRÍCULA', '', ''],
        ...$alumnos,
    ];
    $libro = new Spreadsheet;
    $hoja = $libro->getActiveSheet();
    foreach ($filas as $i => $fila) {
        foreach ($fila as $j => $valor) {
            $hoja->setCellValueExplicit([$j + 1, $i + 1], $valor, DataType::TYPE_STRING);
        }
    }
    (new Xlsx($libro))->save($carpeta.DIRECTORY_SEPARATOR.$archivo);
}

it('crea el año, las secciones y matricula a los alumnos de los reportes SIAGIE sin duplicar', function () {
    $carpeta = storage_path('framework/testing/carga-inicial-'.uniqid());
    mkdir($carpeta, 0777, true);

    $alumnos1A = [
        ['1', 'DNI', '70000021', 'VALIDADO', '00000070000021', 'ARCE', 'CHAVEZ', 'MARIO LEONARDO', 'Hombre', '16/01/2014', '12', 'DEFINITIVA', 'ELECTRICIDAD', 'CIRCUITOS DOMICILIARIOS'],
        ['2', '', '', 'NO TIENE', '23021971700099', 'CASTILLO', 'TORRES', 'SAMUEL', 'Hombre', '20/01/2014', '12', 'DEFINITIVA', 'MECÁNICA DE PRODUCCIÓN', 'ARTÍCULOS UTILITARIOS'],
        ['3', 'DNI', '70000022', 'VALIDADO', '00000070000022', 'GALLARDO', 'CUÑA', 'LEANDRO', 'Hombre', '05/12/2013', '12', 'TRASLADADO', '', ''],
        ['4', 'DNI', '81190299', 'VALIDADO', '00000081190299', 'PEREZ', 'LUNA', 'ANA', 'Mujer', '05/12/2013', '12', 'DEFINITIVA', '', ''],
    ];
    reporteSiagieSeccion($carpeta, '1RO A.xlsx', 'PRIMERO', 'A', $alumnos1A);
    // Copia de la misma sección con otro nombre de archivo (pasa en los reportes reales): se omite.
    reporteSiagieSeccion($carpeta, '1RO B.xlsx', 'PRIMERO', 'A', $alumnos1A);
    reporteSiagieSeccion($carpeta, '3RO G.xlsx', 'TERCERO', 'G', [
        ['1', 'DNI', '70000001', 'VALIDADO', '00000070000001', 'ROJAS', 'DIAZ', 'LUIS', 'Hombre', '01/01/2012', '14', 'DEFINITIVA', 'ELECTRICIDAD', 'INSTALACIONES'],
    ]);

    $this->artisan('sigi:carga-inicial', ['carpeta' => $carpeta, '--anio' => 2026])
        ->expectsOutputToContain('se omitió por estar repetido')
        ->assertSuccessful();

    $anio = AnioEscolar::query()->sole();
    expect($anio->anio)->toBe(2026)
        ->and($anio->estado)->toBe('activo')
        ->and(Seccion::query()->where('anio_escolar_id', $anio->id)->count())->toBe(35)
        ->and(Matricula::query()->count())->toBe(5)
        ->and(Matricula::query()->where('estado', 'trasladado')->count())->toBe(1)
        ->and(InscripcionTaller::query()->whereNotNull('taller_id')->count())->toBe(3)
        ->and(ModuloFormativo::query()->count())->toBe(3);

    // Alumna DEFINITIVA sin especialidad en el SIAGIE: queda matriculada con el taller pendiente.
    expect(InscripcionTaller::query()->whereNull('taller_id')->count())->toBe(2);

    // Idempotente
    $this->artisan('sigi:carga-inicial', ['carpeta' => $carpeta])->assertSuccessful();
    expect(Matricula::query()->count())->toBe(5)
        ->and(InscripcionTaller::query()->count())->toBe(5);
});

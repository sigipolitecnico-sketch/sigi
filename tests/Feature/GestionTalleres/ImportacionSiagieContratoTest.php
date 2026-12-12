<?php

use App\Modules\Administracion\Contracts\PreparacionAnioEscolarService;
use App\Modules\GestionTalleres\Contracts\ImportacionSiagieService;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Services\DirectorioTalleresService;
use App\Modules\GestionTalleres\Services\TrasladadosRetiradosTallerService;
use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

function xlsxSiagieContrato(string $ruta, string $grado, string $letra, array $alumnos): void
{
    $filas = [
        ['Estudiantes por grado, sección y especialidad ocupacional - 2026'],
        ['', 'CÓDIGO MODULAR', 'INSTITUCIÓN EDUCATIVA', 'MODALIDAD', 'GRADO', 'NIVEL', 'TURNO', 'SECCIÓN'],
        ['', '0636019-0', 'POLITECNICO', 'Educación Básica Regular', $grado, 'Secundaria', 'MAÑANA', $letra],
        ['ÍTEM', 'ESTUDIANTE', '', '', '', '', '', '', '', '', '', '', 'ESPECIALIDAD OCUPACIONAL', 'MÓDULO FORMATIVO'],
        ['', 'TIPO DE DOCUMENTO', 'NÚMERO DE DOCUMENTO', 'VALIDADO CON RENIEC', 'CÓDIGO DEL ESTUDIANTE', 'APELLIDO PATERNO', 'APELLIDO MATERNO', 'NOMBRES', 'SEXO', 'FECHA DE NACIMIENTO', 'EDAD (AL 31 DE MARZO)', 'ESTADO DE MATRÍCULA', '', ''],
        ...$alumnos,
    ];
    $libro = new Spreadsheet;
    foreach ($filas as $i => $fila) {
        foreach ($fila as $j => $valor) {
            $libro->getActiveSheet()->setCellValueExplicit([$j + 1, $i + 1], $valor, DataType::TYPE_STRING);
        }
    }
    (new Xlsx($libro))->save($ruta);
}

it('importa un reporte SIAGIE por contrato: definitivo sin taller a Asignación inicial y trasladado directo a Trasladados y Retirados', function () {
    $anio = app(PreparacionAnioEscolarService::class)->preparar(2030, ['A']);

    $ruta = storage_path('framework/testing/siagie-contrato-'.uniqid().'.xlsx');
    @mkdir(dirname($ruta), 0777, true);
    xlsxSiagieContrato($ruta, 'SEGUNDO', 'A', [
        ['1', 'DNI', '70000021', 'VALIDADO', '00000070000021', 'ARCE', 'CHAVEZ', 'MARIO', 'Hombre', '16/01/2013', '13', 'DEFINITIVA', 'ELECTRICIDAD', 'CIRCUITOS'],
        ['2', 'DNI', '81190299', 'VALIDADO', '00000081190299', 'PEREZ', 'LUNA', 'ANA', 'Mujer', '05/12/2012', '13', 'DEFINITIVA', '', ''],
        ['3', 'DNI', '70000022', 'VALIDADO', '00000070000022', 'GALLARDO', 'CUÑA', 'LEANDRO', 'Hombre', '05/12/2012', '13', 'TRASLADADO', '', ''],
    ]);

    $importacion = app(ImportacionSiagieService::class);

    expect($importacion->leerCabecera($ruta))->toBe(['grado' => 'SEGUNDO', 'seccion' => 'A', 'filas' => 3]);

    $vista = $importacion->previsualizar($ruta, $anio['id']);
    expect($vista['total_filas'])->toBe(3)
        ->and($vista['validas'])->toBe(3)
        ->and($vista['observaciones'])->toBe([]);

    $resultado = $importacion->confirmar($vista['lote_id'], 0);
    expect($resultado['matriculados_oficina'])->toBe(3)
        ->and(InscripcionTaller::query()->whereNotNull('taller_id')->count())->toBe(1)
        ->and($resultado['salidas_registradas'])->toBe(1)
        ->and(Matricula::query()->where('estado', 'trasladado')->count())->toBe(1)
        ->and(InscripcionTaller::query()->count())->toBe(3);

    // Asignación inicial: solo la alumna definitiva sin taller (el trasladado NO aparece aquí)
    $pendientes = app(DirectorioTalleresService::class)->estudiantesPendientesAsignacion($anio['id']);
    expect(array_column($pendientes, 'numero_documento'))->toBe(['81190299']);

    // Trasladados y Retirados: el alumno marcado TRASLADADO en el SIAGIE aparece directamente
    $datos = app(TrasladadosRetiradosTallerService::class)->datosDelAnio($anio['id']);
    expect(array_column($datos['salidas'], 'numero_documento'))->toBe(['70000022'])
        ->and(array_column($datos['activos_elegibles'], 'numero_documento'))->not->toContain('70000022');

    @unlink($ruta);
});

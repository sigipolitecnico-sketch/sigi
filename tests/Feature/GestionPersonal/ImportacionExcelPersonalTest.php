<?php

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Models\PersonalAreaCurso;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::where('usuario', 'admin')->firstOrFail();
});

/**
 * Genera un UploadedFile .xlsx real en memoria usando maatwebsite/excel.
 *
 * @param  list<string>  $cabeceras
 * @param  list<list<mixed>>  $filas
 */
function crearArchivoExcelPrueba(array $cabeceras, array $filas, string $nombre = 'personal.xlsx'): UploadedFile
{
    $export = new class($cabeceras, $filas) implements FromArray, WithHeadings
    {
        public function __construct(
            private readonly array $cabeceras,
            private readonly array $filas,
        ) {}

        public function headings(): array
        {
            return $this->cabeceras;
        }

        public function array(): array
        {
            return $this->filas;
        }
    };

    $binario = Excel::raw($export, ExcelFormat::XLSX);

    return UploadedFile::fake()->createWithContent($nombre, $binario);
}

it('descarga la plantilla oficial .xlsx de importacion de personal', function () {
    $respuesta = $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->get(route('personal.importar.plantilla'));

    $respuesta->assertOk();
    expect((string) $respuesta->headers->get('content-disposition'))
        ->toContain('plantilla_personal_sigi.xlsx');
});

it('previsualiza un Excel valido detectando altas y actualizaciones por DNI y confirma la carga recalculando horas', function () {
    $existente = Personal::create([
        'nombres' => 'Juan',
        'apellido_paterno' => 'Pérez',
        'apellido_materno' => 'Gómez',
        'dni' => '40506070',
        'cargo' => 'Docente',
        'condicion_laboral' => 'contratado',
        'total_horas' => 10,
    ]);
    PersonalAreaCurso::create([
        'personal_id' => $existente->id,
        'nombre' => 'Historia',
        'horas' => 10,
        'activo' => true,
    ]);

    $cabeceras = [
        'dni', 'apellido_paterno', 'apellido_materno', 'nombres',
        'cargo', 'especialidad', 'condicion_laboral', 'celular',
        'aulas_a_cargo', 'fecha_ingreso', 'areas_cursos',
    ];

    $archivo = crearArchivoExcelPrueba($cabeceras, [
        // Fila 2: actualiza a Juan Perez (cambia a nombrado, celular nuevo, conserva su carga porque areas_cursos va vacio)
        ['40506070', 'Pérez', 'Gómez', 'Juan Carlos', 'Docente', 'Ciencias Sociales', 'nombrado', '959111222', '', '2019-03-01', ''],
        // Fila 3: nuevo docente con DNI y dos cursos (14 + 6 = 20 horas)
        ['48889999', 'Flores', 'Ríos', 'Marta Elena', 'Docente', 'Ciencia y Tecnología', 'contratado', '959333444', '', '15/03/2026', 'Biología:14; Química:6'],
        // Fila 4: nuevo auxiliar sin DNI pendiente de regularizar
        ['', 'Chávez', '', 'Roberto', 'Auxiliar de Educación', '', 'contratado', '959555666', '3ro A, 3ro B', '2026-03-02', ''],
    ]);

    // Paso 1: Previsualizar (aun no escribe en BD)
    $conteoInicial = Personal::count();

    $respuestaPrev = $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.importar.previsualizar'), [
            'archivo' => $archivo,
        ]);

    $respuestaPrev->assertRedirect();
    expect(Personal::count())->toBe($conteoInicial);

    $urlPrevia = $respuestaPrev->headers->get('Location');
    $vistaPrevia = $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->get($urlPrevia);

    $loteId = null;
    $vistaPrevia->assertOk()
        ->assertInertia(function (Assert $page) use (&$loteId) {
            $page->component('GestionPersonal/Importar')
                ->where('previsualizacion.total_filas', 3)
                ->where('previsualizacion.validas', 3)
                ->where('previsualizacion.con_errores', 0)
                ->where('previsualizacion.nuevos', 2)
                ->where('previsualizacion.actualizaciones', 1);

            $loteId = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    expect($loteId)->toBeString()->not->toBeEmpty();

    // Paso 2: Confirmar lote
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.importar.confirmar'), [
            'lote_id' => $loteId,
        ])
        ->assertRedirect(route('personal.index'));

    $existente->refresh();
    expect($existente->nombres)->toBe('Juan Carlos')
        ->and($existente->condicion_laboral)->toBe('nombrado')
        ->and($existente->total_horas)->toBe(10); // conservo Historia 10h

    $marta = Personal::where('dni', '48889999')->firstOrFail();
    expect($marta->total_horas)->toBe(20)
        ->and($marta->fecha_ingreso?->toDateString())->toBe('2026-03-15')
        ->and($marta->areasCursosActivos()->count())->toBe(2);

    $roberto = Personal::where('apellido_paterno', 'Chávez')->where('nombres', 'Roberto')->firstOrFail();
    expect($roberto->dni)->toBeNull()
        ->and($roberto->aulas_a_cargo)->toBe('3ro A, 3ro B');

    expect(
        DB::table('audit_log')
            ->where('accion', 'importar_personal_excel')
            ->where('tabla', 'personal')
            ->exists()
    )->toBeTrue();
});

it('detecta errores por fila en la vista previa, bloquea confirmacion directa y permite importar solo filas validas cuando se autoriza', function () {
    $cabeceras = [
        'dni', 'apellido_paterno', 'apellido_materno', 'nombres',
        'cargo', 'condicion_laboral', 'fecha_ingreso', 'areas_cursos',
    ];

    $archivo = crearArchivoExcelPrueba($cabeceras, [
        // Fila 2 valida
        ['47771111', 'Rojas', 'Paz', 'Gabriela', 'Docente', 'nombrado', '2024-03-01', 'Arte:12'],
        // Fila 3 invalida: DNI de 7 digitos y condicion desconocida
        ['1234567', 'Luna', 'Sol', 'Diego', 'Docente', 'temporal', '2024-03-01', ''],
        // Fila 4 invalida: DNI duplicado dentro del mismo archivo (igual a fila 2) y sin apellido paterno
        ['47771111', '', 'Torres', 'Iván', 'Auxiliar', 'contratado', 'fecha-mala', ''],
    ]);

    $respuestaPrev = $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.importar.previsualizar'), [
            'archivo' => $archivo,
        ]);

    $urlPrevia = (string) $respuestaPrev->headers->get('Location');
    $loteId = null;

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->get($urlPrevia)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$loteId) {
            $page->where('previsualizacion.total_filas', 3)
                ->where('previsualizacion.validas', 1)
                ->where('previsualizacion.con_errores', 2);

            $loteId = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    // Sin marcar omitir_errores: bloquea confirmacion y no crea nada
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->from($urlPrevia)
        ->post(route('personal.importar.confirmar'), [
            'lote_id' => $loteId,
            'omitir_errores' => false,
        ])
        ->assertRedirect($urlPrevia)
        ->assertSessionHasErrors('lote_id');

    expect(Personal::where('dni', '47771111')->exists())->toBeFalse();

    // Marcando omitir_errores: importa unicamente la fila valida (Gabriela Rojas, 12h)
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.importar.confirmar'), [
            'lote_id' => $loteId,
            'omitir_errores' => true,
        ])
        ->assertRedirect(route('personal.index'));

    $gabriela = Personal::where('dni', '47771111')->firstOrFail();
    expect($gabriela->total_horas)->toBe(12)
        ->and(Personal::where('apellido_paterno', 'Luna')->exists())->toBeFalse();
});

<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $this->grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->grado2 = Grado::query()->where('numero', 2)->firstOrFail();

    $this->sec1A = Seccion::firstOrCreate(
        ['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $this->grado1->id, 'letra' => 'A'],
        ['activo' => true],
    );
    $this->sec2A = Seccion::firstOrCreate(
        ['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $this->grado2->id, 'letra' => 'A'],
        ['activo' => true],
    );

    $this->tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();
    $this->tallerMpro = Taller::query()->where('codigo', 'MPRO')->firstOrFail();

    $this->conceptoElec = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'nombre' => 'Cuota Materiales Electricidad',
        'monto' => 35.00,
        'orden' => 1,
        'activo' => true,
    ]);
});

/**
 * @param  list<list<mixed>>  $filasHoja
 */
function crearXlsxCrudoSiagie(array $filasHoja, string $nombre = 'siagie_1ro_a.xlsx'): UploadedFile
{
    $export = new class($filasHoja) implements FromArray
    {
        public function __construct(
            private readonly array $filasHoja,
        ) {}

        public function array(): array
        {
            return $this->filasHoja;
        }
    };

    $binario = Excel::raw($export, ExcelFormat::XLSX);

    return UploadedFile::fake()->createWithContent($nombre, $binario);
}

it('importa la nomina oficial SIAGIE en Oficina registrando estudiantes y matriculas sin alimentar talleres ni modulos formativos para nuevos ingresantes', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $moduloElec = 'MANTENIMIENTO PREVENTIVO Y CORRECTIVO BÁSICO DE CIRCUITOS ELÉCTRICOS DOMICILIARIOS';

    $filasSiagie = [
        ['', '', '', '', '', '', '', '', '', '', '', '', 'FECHA DE EMISIÓN', 'HORA'],
        ['Estudiantes por grado, sección y especialidad ocupacional - 2026', '', '', '', '', '', '', '', '', '', '', '', '20/10/2026', '10:48:05'],
        ['', 'CÓDIGO MODULAR', 'INSTITUCIÓN EDUCATIVA', 'MODALIDAD', 'GRADO', 'NIVEL', 'TURNO', 'SECCIÓN', '', '', '', '', '', ''],
        ['', '0636019-0', 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA', 'Educación Básica Regular', 'PRIMERO', 'Secundaria', 'MAÑANA', 'A', '', '', '', '', '', ''],
        ['ÍTEM', 'ESTUDIANTE', '', '', '', '', '', '', '', '', '', '', 'ESPECIALIDAD OCUPACIONAL', 'MÓDULO FORMATIVO'],
        ['', 'TIPO DE DOCUMENTO', 'NÚMERO DE DOCUMENTO', 'VALIDADO CON RENIEC', 'CÓDIGO DEL ESTUDIANTE', 'APELLIDO PATERNO', 'APELLIDO MATERNO', 'NOMBRES', 'SEXO', 'FECHA DE NACIMIENTO', 'EDAD (AL 31 DE MARZO)', 'ESTADO DE MATRÍCULA', '', ''],
        ['1', 'DNI', '70000021', 'VALIDADO', '00000070000021', 'ARCE', 'CHAVEZ', 'MARIO LEONARDO ZENON', 'Hombre', '16/01/2014', '12', 'DEFINITIVA', 'ELECTRICIDAD', $moduloElec],
        ['5', '', '', 'NO TIENE', '23021971700099', 'CASTILLO', 'TORRES', 'SAMUEL FELIPE', 'Hombre', '20/01/2014', '12', 'DEFINITIVA', 'MECÁNICA DE PRODUCCIÓN', 'SOLDADURA BÁSICA'],
        ['14', 'DNI', '70000022', 'VALIDADO', '00000070000022', 'GALLARDO', 'CUÑA', 'LEANDRO FAUSTO', 'Hombre', '05/12/2013', '12', 'TRASLADADO', '', ''],
    ];

    $archivo = crearXlsxCrudoSiagie($filasSiagie);

    $prevResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => $archivo,
            'anio_escolar_id' => $this->anioActivo->id,
        ]);

    $prevResp->assertRedirect();

    $loteId = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prevResp->headers->get('Location'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$loteId) {
            $page->component('OficinaMatricula/Nominas/Importar')
                ->where('previsualizacion.grado_detectado', 'PRIMERO')
                ->where('previsualizacion.seccion_detectada', 'A')
                ->where('previsualizacion.total_filas', 3)
                ->where('previsualizacion.validas', 3)
                ->where('previsualizacion.con_errores', 0);

            $loteId = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), [
            'lote_id' => $loteId,
        ])
        ->assertRedirect(route('oficina.index'));

    // 1. Estudiantes y matriculas registrados correctamente en Oficina (sin campos sexo/nacimiento)
    $mario = Estudiante::query()->where('numero_documento', '70000021')->firstOrFail();
    $samuel = Estudiante::query()->where('codigo_siagie', '23021971700099')->firstOrFail();
    $leandro = Estudiante::query()->where('numero_documento', '70000022')->firstOrFail();

    expect($mario->codigo_siagie)->toBe('00000070000021')
        ->and($samuel->numero_documento)->toBeNull()
        ->and($leandro->estado)->toBe('trasladado');

    expect(Matricula::query()->where('estudiante_id', $mario->id)->where('estado', 'matriculado')->exists())->toBeTrue()
        ->and(Matricula::query()->where('estudiante_id', $samuel->id)->where('estado', 'matriculado')->exists())->toBeTrue()
        ->and(Matricula::query()->where('estudiante_id', $leandro->id)->where('estado', 'trasladado')->exists())->toBeTrue();

    // 2. Desacoplado de GestionTalleres: Oficina NO asigna taller ni crea ModuloFormativo desde su importacion SIAGIE
    expect(InscripcionTaller::query()->where('anio_escolar_id', $this->anioActivo->id)->count())->toBe(0)
        ->and(ModuloFormativo::query()->where('anio_escolar_id', $this->anioActivo->id)->count())->toBe(0);
});

it('actualiza a TRASLADADO en Oficina al reimportar una nomina SIAGIE conservando intactas la inscripcion de taller y cuotas que ya tuviera en GestionTalleres', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $mario = Estudiante::create([
        'apellido_paterno' => 'ARCE',
        'apellido_materno' => 'CHAVEZ',
        'nombres' => 'MARIO LEONARDO',
        'tipo_documento' => 'dni',
        'numero_documento' => '70000021',
        'codigo_siagie' => '00000070000021',
        'estado' => 'activo',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $mario->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $inscripcion = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $mario->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'primera_asignacion',
    ]);
    $pagoDeuda = PagoEstudiante::create([
        'inscripcion_id' => $inscripcion->id,
        'concepto_pago_id' => $this->conceptoElec->id,
        'monto' => 35.0,
        'estado' => 'deuda',
    ]);

    $filasSubida2 = [
        ['', 'GRADO', 'SECCIÓN', '', '', '', '', '', '', ''],
        ['', 'PRIMERO', 'A', '', '', '', '', '', '', ''],
        ['ÍTEM', 'ESTUDIANTE', '', '', '', '', '', '', 'ESPECIALIDAD OCUPACIONAL', 'MÓDULO FORMATIVO'],
        ['', 'TIPO DE DOCUMENTO', 'NÚMERO DE DOCUMENTO', 'CÓDIGO DEL ESTUDIANTE', 'APELLIDO PATERNO', 'APELLIDO MATERNO', 'NOMBRES', 'ESTADO DE MATRÍCULA', '', ''],
        ['1', 'DNI', '70000021', '00000070000021', 'ARCE', 'CHAVEZ', 'MARIO LEONARDO', 'TRASLADADO', '', ''],
    ];

    $prev2 = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => crearXlsxCrudoSiagie($filasSubida2, 'siagie_octubre.xlsx'),
            'anio_escolar_id' => $this->anioActivo->id,
        ]);

    $lote2 = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prev2->headers->get('Location'))
        ->assertInertia(function (Assert $page) use (&$lote2) {
            $page->where('previsualizacion.actualizaciones_ficha', 1)
                ->where('previsualizacion.filas.0.operacion_etiqueta', 'Actualizar ficha y marcar trasladado');
            $lote2 = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), ['lote_id' => $lote2])
        ->assertRedirect(route('oficina.index'));

    expect($mat->fresh()->estado)->toBe('trasladado')
        ->and($mario->fresh()->estado)->toBe('trasladado')
        ->and($inscripcion->fresh()->taller_id)->toBe($this->tallerElec->id)
        ->and($pagoDeuda->fresh()->estado)->toBe('deuda');
});

it('acepta tambien el archivo CSV real exportado por SIAGIE y hereda taller del anio previo por continuidad anual', function () {
    $anioAnterior = AnioEscolar::firstOrCreate(
        ['anio' => $this->anioActivo->anio - 1],
        ['estado' => 'cerrado'],
    );
    $secAnt = Seccion::firstOrCreate(
        ['anio_escolar_id' => $anioAnterior->id, 'grado_id' => $this->grado1->id, 'letra' => 'A'],
        ['activo' => true],
    );

    $antiguo = Estudiante::create([
        'apellido_paterno' => 'ARCE',
        'apellido_materno' => 'CHAVEZ',
        'nombres' => 'MARIO LEONARDO ZENON',
        'tipo_documento' => 'dni',
        'numero_documento' => '70000021',
        'codigo_siagie' => '00000070000021',
        'estado' => 'activo',
    ]);
    $matAntigua = Matricula::create([
        'estudiante_id' => $antiguo->id,
        'anio_escolar_id' => $anioAnterior->id,
        'seccion_id' => $secAnt->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $matAntigua->id,
        'estudiante_id' => $antiguo->id,
        'anio_escolar_id' => $anioAnterior->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'primera_asignacion',
    ]);

    $csvContenido = implode("\n", [
        ',,,,,,,,,,,,FECHA DE EMISIÓN,HORA',
        '"Estudiantes por grado, sección y especialidad ocupacional - 2026",,,,,,,,,,,,20/10/2026,10:48:05',
        ',CÓDIGO MODULAR,INSTITUCIÓN EDUCATIVA,MODALIDAD,GRADO,NIVEL,TURNO,SECCIÓN,,,,,,',
        ',0636019-0,POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA,Educación Básica Regular,SEGUNDO,Secundaria,MAÑANA,A,,,,,,',
        'ÍTEM,ESTUDIANTE,,,,,,,,,,,ESPECIALIDAD OCUPACIONAL,MÓDULO FORMATIVO',
        ',TIPO DE DOCUMENTO,NÚMERO DE DOCUMENTO,VALIDADO CON RENIEC,CÓDIGO DEL ESTUDIANTE,APELLIDO PATERNO,APELLIDO MATERNO,NOMBRES,SEXO,FECHA DE NACIMIENTO,EDAD (AL 31 DE MARZO),ESTADO DE MATRÍCULA,,',
        '1,DNI,70000021,VALIDADO,00000070000021,ARCE,CHAVEZ,MARIO LEONARDO ZENON,Hombre,16/01/2014,13,DEFINITIVA,electricidad,INSTALACIONES ELÉCTRICAS DE INTERIORES',
    ]);

    $archivoCsv = UploadedFile::fake()->createWithContent('nomina_2do_a.csv', $csvContenido);

    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $prev = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => $archivoCsv,
            'anio_escolar_id' => $this->anioActivo->id,
        ]);

    $lote = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prev->headers->get('Location'))
        ->assertInertia(function (Assert $page) use (&$lote) {
            $page->where('previsualizacion.validas', 1)
                ->where('previsualizacion.filas.0.grado_etiqueta', '2do A');
            $lote = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), ['lote_id' => $lote])
        ->assertRedirect(route('oficina.index'));

    $insActual = InscripcionTaller::query()
        ->where('estudiante_id', $antiguo->id)
        ->where('anio_escolar_id', $this->anioActivo->id)
        ->firstOrFail();

    expect($insActual->taller_id)->toBe($this->tallerElec->id)
        ->and($insActual->origen)->toBe('heredado');
});

it('importa sin agotar memoria un Excel SIAGIE de 28 alumnos con filas vacias intermedias y celdas fantasma hasta XFD y fila 50000', function () {
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();

    $filas = [
        ['', '', '', '', '', '', '', '', '', '', '', '', 'FECHA DE EMISIÓN', 'HORA'],
        ['Estudiantes por grado, sección y especialidad ocupacional - 2026                                              ', '', '', '', '', '', '', '', '', '', '', '', '20/10/2026', '10:48:05'],
        [],
        [],
        ['', 'CÓDIGO MODULAR', 'INSTITUCIÓN EDUCATIVA', 'MODALIDAD', 'GRADO', 'NIVEL', 'TURNO', 'SECCIÓN'],
        ['', '0636019-0', 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA', 'Educación Básica Regular      ', 'PRIMERO                       ', 'Secundaria                    ', 'MAÑANA', 'A                             '],
        [],
        ['ÍTEM', 'ESTUDIANTE', '', '', '', '', '', '', '', '', '', '', 'ESPECIALIDAD OCUPACIONAL', 'MÓDULO FORMATIVO'],
        ['', 'TIPO DE DOCUMENTO', 'NÚMERO DE DOCUMENTO', 'VALIDADO CON RENIEC', 'CÓDIGO DEL ESTUDIANTE', 'APELLIDO PATERNO', 'APELLIDO MATERNO', 'NOMBRES', 'SEXO', 'FECHA DE NACIMIENTO', 'EDAD (AL 31 DE MARZO)', 'ESTADO DE MATRÍCULA', '', ''],
    ];

    for ($n = 1; $n <= 28; $n++) {
        if ($n === 5) {
            $filas[] = [(string) $n, '', '', 'NO TIENE', '23021971700099', 'CASTILLO', 'TORRES', 'SAMUEL FELIPE', 'Hombre', '20/01/2014', '12', 'DEFINITIVA', 'MECÁNICA DE PRODUCCIÓN', 'DISEÑO Y FABRICACIÓN DE ARTÍCULOS UTILITARIOS'];
        } elseif ($n === 14) {
            $filas[] = [(string) $n, 'DNI', '70000022', 'VALIDADO', '00000070000022', 'GALLARDO', 'CUÑA', 'LEANDRO FAUSTO', 'Hombre', '05/12/2013', '12', 'TRASLADADO', '', ''];
        } else {
            $dni = str_pad((string) (78000000 + $n), 8, '0', STR_PAD_LEFT);
            $siagie = '000000'.$dni;
            $filas[] = [(string) $n, 'DNI', $dni, 'VALIDADO', $siagie, "APELLIDO{$n}", "MATERNO{$n}", "ALUMNO {$n}", 'Hombre', '16/01/2014', '12', 'DEFINITIVA', 'ELECTRICIDAD', 'MÓDULO'];
        }
    }

    foreach ($filas as $rIdx => $celdas) {
        foreach ($celdas as $cIdx => $val) {
            if ($val !== '') {
                $colLetra = Coordinate::stringFromColumnIndex($cIdx + 1);
                $sheet->setCellValueExplicit(
                    $colLetra.($rIdx + 1),
                    $val,
                    DataType::TYPE_STRING,
                );
            }
        }
    }

    $sheet->getStyle('A1:XFD20')->getFont()->setName('Calibri');
    $sheet->setCellValue('XFD1', '   ');
    $sheet->setCellValue('A50000', '   ');

    $hojaExtra = $spreadsheet->createSheet();
    $hojaExtra->setTitle('Auxiliar');
    $hojaExtra->setCellValue('A1', 'DATOS BASURA');

    $tmp = tempnam(sys_get_temp_dir(), 'siagie_mem_').'.xlsx';
    (new Xlsx($spreadsheet))->save($tmp);
    $spreadsheet->disconnectWorksheets();
    unset($spreadsheet);

    $contenido = (string) file_get_contents($tmp);
    @unlink($tmp);

    $archivo = UploadedFile::fake()->createWithContent('nomina_1ro_a_siagie.xlsx', $contenido);
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    gc_collect_cycles();
    $memAntes = memory_get_usage(false);

    $prev = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => $archivo,
            'anio_escolar_id' => $this->anioActivo->id,
        ]);

    $deltaMb = (memory_get_usage(false) - $memAntes) / 1048576;
    expect($deltaMb)->toBeLessThan(25.0);

    $prev->assertRedirect();

    $lote = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prev->headers->get('Location'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$lote) {
            $page->where('previsualizacion.grado_detectado', 'PRIMERO')
                ->where('previsualizacion.seccion_detectada', 'A')
                ->where('previsualizacion.total_filas', 28)
                ->where('previsualizacion.validas', 28)
                ->where('previsualizacion.con_errores', 0);
            $lote = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), ['lote_id' => $lote])
        ->assertRedirect(route('oficina.index'));

    expect(Matricula::query()->where('anio_escolar_id', $this->anioActivo->id)->where('estado', 'matriculado')->count())->toBe(27)
        ->and(Matricula::query()->where('anio_escolar_id', $this->anioActivo->id)->where('estado', 'trasladado')->count())->toBe(1);
});

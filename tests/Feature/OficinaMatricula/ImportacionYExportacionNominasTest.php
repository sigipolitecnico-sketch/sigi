<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\OficinaMatricula\Events\EstudianteMatriculado;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Inertia\Testing\AssertableInertia as Assert;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();

    $this->sec1A = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado1->id, 'letra' => 'A', 'activo' => true]);
    $this->sec2B = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'B', 'activo' => true]);
    $this->sec2C = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'C', 'activo' => true]);
});

/**
 * @param  list<string>  $cabeceras
 * @param  list<list<mixed>>  $filas
 */
function crearExcelNominaSiagiePrueba(array $cabeceras, array $filas, string $nombre = 'nomina_siagie.xlsx'): UploadedFile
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

it('previsualiza e importa nominas compatibles con SIAGIE sin autogenerar codigo_siagie y exporta nominas en Excel y PDF', function () {
    Event::fake([EstudianteMatriculado::class]);

    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    // Descarga de plantilla oficial
    $plantillaResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.nominas.plantilla'));
    $plantillaResp->assertOk();
    expect((string) $plantillaResp->headers->get('content-disposition'))
        ->toContain('plantilla_nomina_siagie_sigi.xlsx');

    // Estudiante ya matriculado en el anio: la importacion solo debe actualizar su ficha sin duplicar matricula
    $yaMatriculado = Estudiante::create([
        'apellido_paterno' => 'Salazar',
        'apellido_materno' => 'Ríos',
        'nombres' => 'Valeria',
        'tipo_documento' => 'dni',
        'numero_documento' => '72112233',
        'estado' => 'activo',
    ]);
    Matricula::create([
        'estudiante_id' => $yaMatriculado->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);

    $cabeceras = [
        'codigo_siagie', 'tipo_documento', 'numero_documento',
        'apellido_paterno', 'apellido_materno', 'nombres',
        'grado', 'seccion', 'tipo_matricula', 'direccion',
        'apoderado_apellidos', 'apoderado_nombres', 'apoderado_tipo_documento', 'apoderado_numero_documento', 'apoderado_telefono',
    ];

    $archivo = crearExcelNominaSiagiePrueba($cabeceras, [
        // Fila 2: Nuevo alumno peruano con SIAGIE oficial
        ['20260055443322', 'dni', '75998877', 'Vilca', 'Apaza', 'Joaquín', '1ro', 'A', 'nuevo', 'Av. Ejército 101', 'Vilca Ramos', 'Pedro', 'dni', '40123456', '959111000'],
        // Fila 3: Extranjera con CE y SIN SIAGIE (jamas debe autogenerarse)
        ['', 'ce', 'CE00556677', 'Mendoza', 'Suárez', 'Mariana', '2do', 'B', 'traslado', 'Calle Ugarte 205', 'Suárez Díaz', 'Laura', 'ce', 'CE00112233', '958222333'],
        // Fila 4: Alumna ya matriculada en el anio -> actualiza direccion y SIAGIE sin duplicar matricula
        ['20260099887766', 'dni', '72112233', 'Salazar', 'Ríos', 'Valeria', '1ro', 'A', 'nuevo', 'Urb. Quinta Tristán B-4', '', '', '', '', ''],
    ]);

    $prevResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => $archivo,
            'anio_escolar_id' => $this->anioActivo->id,
        ]);

    $prevResp->assertRedirect();
    // Aun no persiste las dos nuevas fichas antes de confirmar
    expect(Estudiante::query()->count())->toBe(1);

    $loteId = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prevResp->headers->get('Location'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$loteId) {
            $page->component('OficinaMatricula/Nominas/Importar')
                ->where('previsualizacion.total_filas', 3)
                ->where('previsualizacion.validas', 3)
                ->where('previsualizacion.con_errores', 0)
                ->where('previsualizacion.nuevas_matriculas', 2)
                ->where('previsualizacion.actualizaciones_ficha', 1);

            $loteId = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    expect($loteId)->toBeString()->not->toBeEmpty();

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), [
            'lote_id' => $loteId,
        ])
        ->assertRedirect(route('oficina.index'));

    expect(Estudiante::query()->count())->toBe(3)
        ->and(Matricula::query()->where('anio_escolar_id', $this->anioActivo->id)->count())->toBe(3);

    $mariana = Estudiante::query()->where('numero_documento', 'CE00556677')->firstOrFail();
    expect($mariana->codigo_siagie)->toBeNull(); // Prohibido autogenerar

    $yaMatriculado->refresh();
    expect($yaMatriculado->direccion)->toBe('Urb. Quinta Tristán B-4')
        ->and($yaMatriculado->codigo_siagie)->toBe('20260099887766');

    // EstudianteMatriculado solo se emitio para las 2 nuevas matriculas
    Event::assertDispatchedTimes(EstudianteMatriculado::class, 2);

    // Exportacion oficial de nominas en Excel y PDF
    $excelResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.nominas.exportar.excel', ['anio_escolar_id' => $this->anioActivo->id, 'seccion_id' => $this->sec1A->id]));
    $excelResp->assertOk();
    expect((string) $excelResp->headers->get('content-disposition'))->toContain('.xlsx');

    $pdfResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.nominas.exportar.pdf', ['anio_escolar_id' => $this->anioActivo->id, 'seccion_id' => $this->sec1A->id]));
    $pdfResp->assertOk();
    expect((string) $pdfResp->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($pdfResp->getContent(), 0, 4))->toBe('%PDF');
});

it('bloquea confirmacion directa de nomina con filas observadas y permite importar solo filas validas con omitir_errores', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $cabeceras = ['codigo_siagie', 'tipo_documento', 'numero_documento', 'apellido_paterno', 'nombres', 'grado', 'seccion'];
    $archivo = crearExcelNominaSiagiePrueba($cabeceras, [
        ['', 'dni', '74112233', 'Tapia', 'Bruno', '1ro', 'A'],
        ['999', 'dni', '123', 'Error', 'Fila', '9no', 'Z'], // SIAGIE invalido, DNI invalido y seccion inexistente
    ]);

    $prevResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), ['archivo' => $archivo]);

    $urlPrevia = (string) $prevResp->headers->get('Location');
    $loteId = null;

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get($urlPrevia)
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$loteId) {
            $page->where('previsualizacion.validas', 1)
                ->where('previsualizacion.con_errores', 1);
            $loteId = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from($urlPrevia)
        ->post(route('oficina.nominas.importar.confirmar'), [
            'lote_id' => $loteId,
            'omitir_errores' => false,
        ])
        ->assertRedirect($urlPrevia)
        ->assertSessionHasErrors('lote_id');

    expect(Estudiante::query()->where('numero_documento', '74112233')->exists())->toBeFalse();

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), [
            'lote_id' => $loteId,
            'omitir_errores' => true,
        ])
        ->assertRedirect(route('oficina.index'));

    expect(Estudiante::query()->where('numero_documento', '74112233')->exists())->toBeTrue();
});

it('permite corregir el salon equivocado volviendo a subir el Excel con la seccion correcta mostrando el cambio en vista previa y actualizando seccion_id al confirmar', function () {
    Event::fake([EstudianteMatriculado::class]);

    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    // Excel SIN columnas de grado ni seccion (usa el selector seccion_defecto_id)
    $cabeceras = ['codigo_siagie', 'tipo_documento', 'numero_documento', 'apellido_paterno', 'apellido_materno', 'nombres'];
    $filas = [
        ['20260033445566', 'dni', '76123987', 'Puma', 'Hancco', 'Rodrigo'],
        ['', '', '', 'Quispe', 'Mamani', 'Luciana'], // Alumna con documento aun en tramite
    ];

    // 1. Primera subida: la Oficinista selecciona por error 1ro A
    $archivo1 = crearExcelNominaSiagiePrueba($cabeceras, $filas, 'nomina_salon.xlsx');
    $prev1 = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => $archivo1,
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_defecto_id' => $this->sec1A->id,
        ]);

    $lote1 = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prev1->headers->get('Location'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$lote1) {
            $lote1 = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), ['lote_id' => $lote1])
        ->assertRedirect(route('oficina.index'));

    $rodrigo = Estudiante::query()->where('numero_documento', '76123987')->firstOrFail();
    $luciana = Estudiante::query()->where('apellido_paterno', 'Quispe')->where('nombres', 'Luciana')->firstOrFail();

    expect(Matricula::query()->where('estudiante_id', $rodrigo->id)->value('seccion_id'))->toBe($this->sec1A->id)
        ->and(Matricula::query()->where('estudiante_id', $luciana->id)->value('seccion_id'))->toBe($this->sec1A->id);

    // 2. Segunda subida del mismo Excel eligiendo ahora la seccion correcta (2do C)
    $archivo2 = crearExcelNominaSiagiePrueba($cabeceras, $filas, 'nomina_salon.xlsx');
    $prev2 = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.previsualizar'), [
            'archivo' => $archivo2,
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_defecto_id' => $this->sec2C->id,
        ]);

    $lote2 = null;
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get((string) $prev2->headers->get('Location'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use (&$lote2) {
            $page->where('previsualizacion.nuevas_matriculas', 0)
                ->where('previsualizacion.actualizaciones_ficha', 2)
                ->where('previsualizacion.reubicaciones_seccion', 2)
                ->where('previsualizacion.filas.0.accion', 'actualizar_y_mover_seccion')
                ->where('previsualizacion.filas.0.operacion_etiqueta', 'Actualizar ficha y mover de 1ro A a 2do C')
                ->where('previsualizacion.filas.0.seccion_anterior_etiqueta', '1ro A')
                ->where('previsualizacion.filas.0.grado_etiqueta', '2do C')
                ->where('previsualizacion.filas.1.operacion_etiqueta', 'Actualizar ficha y mover de 1ro A a 2do C');

            $lote2 = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    // Al confirmar, actualiza seccion_id de ambas matriculas vigentes a 2do C sin duplicar estudiantes ni matriculas
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.nominas.importar.confirmar'), ['lote_id' => $lote2])
        ->assertRedirect(route('oficina.index'));

    expect(Estudiante::query()->count())->toBe(2)
        ->and(Matricula::query()->where('anio_escolar_id', $this->anioActivo->id)->count())->toBe(2)
        ->and(Matricula::query()->where('estudiante_id', $rodrigo->id)->value('seccion_id'))->toBe($this->sec2C->id)
        ->and(Matricula::query()->where('estudiante_id', $luciana->id)->value('seccion_id'))->toBe($this->sec2C->id)
        ->and(
            DB::table('audit_log')
                ->where('accion', 'reubicar_seccion_nomina')
                ->where('tabla', 'matriculas')
                ->count()
        )->toBe(2);

    // EstudianteMatriculado solo se disparo en la primera importacion (2 veces), no al reubicar
    Event::assertDispatchedTimes(EstudianteMatriculado::class, 2);
});

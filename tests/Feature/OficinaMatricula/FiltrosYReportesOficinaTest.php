<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();

    $this->anioAnterior = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-22',
    ]);
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $this->grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->grado2 = Grado::query()->where('numero', 2)->firstOrFail();

    $this->sec1A2025 = Seccion::create([
        'anio_escolar_id' => $this->anioAnterior->id,
        'grado_id' => $this->grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->sec1A = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $this->grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->sec2B = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $this->grado2->id,
        'letra' => 'B',
        'activo' => true,
    ]);
});

it('filtra matriculas por defecto en matriculado activo, agrupa Trasladados/Retirados en salidas y respeta filtros en nomina Excel/PDF', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $estActivoNuevo = Estudiante::create([
        'apellido_paterno' => 'Alarcón',
        'apellido_materno' => 'Soto',
        'nombres' => 'Mateo',
        'tipo_documento' => 'dni',
        'numero_documento' => '75000001',
        'estado' => 'activo',
    ]);
    Matricula::create([
        'estudiante_id' => $estActivoNuevo->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-01',
    ]);

    $estActivoRatificado = Estudiante::create([
        'apellido_paterno' => 'Benavides',
        'apellido_materno' => 'Paz',
        'nombres' => 'Lucía',
        'tipo_documento' => 'dni',
        'numero_documento' => '75000002',
        'estado' => 'activo',
    ]);
    Matricula::create([
        'estudiante_id' => $estActivoRatificado->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2B->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-02',
    ]);

    $estTrasladado = Estudiante::create([
        'apellido_paterno' => 'Carpio',
        'apellido_materno' => 'Luna',
        'nombres' => 'Sebastián',
        'tipo_documento' => 'dni',
        'numero_documento' => '75000003',
        'estado' => 'trasladado',
        'fecha_salida' => '2026-06-15',
        'motivo_salida' => 'Traslado R.D. 050',
    ]);
    Matricula::create([
        'estudiante_id' => $estTrasladado->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2B->id,
        'tipo' => 'traslado',
        'estado' => 'trasladado',
        'fecha_matricula' => '2026-03-03',
    ]);

    $estRetirado = Estudiante::create([
        'apellido_paterno' => 'Chávez',
        'nombres' => 'Nicolás',
        'tipo_documento' => 'dni',
        'numero_documento' => '75000005',
        'estado' => 'retirado',
        'fecha_salida' => '2026-07-02',
        'motivo_salida' => 'Retiro voluntario',
    ]);
    Matricula::create([
        'estudiante_id' => $estRetirado->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'retirado',
        'fecha_matricula' => '2026-03-03',
    ]);

    $estAnulado = Estudiante::create([
        'apellido_paterno' => 'Díaz',
        'nombres' => 'Renata',
        'tipo_documento' => 'dni',
        'numero_documento' => '75000004',
        'estado' => 'activo',
    ]);
    Matricula::create([
        'estudiante_id' => $estAnulado->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'anulada',
        'anulado_por' => $this->usuario->id,
        'anulado_en' => now(),
        'motivo_anulacion' => 'Error de digitación',
    ]);

    // 0. Portada centrada SigiHubCard de Oficina y Matricula
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OficinaMatricula/Index')
            ->where('metricas.matriculados', 2)
        );

    // 1. Por defecto el listado de matriculas muestra solo "matriculado" (2 activos en aula)
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.matriculas.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('OficinaMatricula/Matriculas/Index')
            ->where('filtros.estado', 'matriculado')
            ->where('filtros.tipo', 'todos')
            ->has('matriculas.data', 2)
        );

    // 2. Exige seleccionar obligatoriamente si es trasladado o retirado al cambiar estado
    $matriculaActiva = Matricula::query()->where('estudiante_id', $estActivoNuevo->id)->firstOrFail();
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.index'))
        ->post(route('oficina.matriculas.estado', $matriculaActiva->id), [
            'estado' => '',
            'fecha_salida' => '2026-08-01',
            'motivo' => 'Intento sin elegir tipo de salida',
        ])
        ->assertSessionHasErrors('estado');

    // 3. Filtros separados ("trasladado" y "retirado") y juntos ("salidas") en Matriculas y en Padron
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.matriculas.index', ['estado' => 'trasladado']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('matriculas.data', 1)
            ->where('matriculas.data.0.estudiante.id', $estTrasladado->id)
        );

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.matriculas.index', ['estado' => 'retirado']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('matriculas.data', 1)
            ->where('matriculas.data.0.estudiante.id', $estRetirado->id)
        );

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.matriculas.index', ['estado' => 'salidas']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filtros.estado', 'salidas')
            ->has('matriculas.data', 2)
        );

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.index', ['estado' => 'trasladado']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('estudiantes.data', 1)
            ->where('estudiantes.data.0.id', $estTrasladado->id)
        );

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.index', ['estado' => 'retirado']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('estudiantes.data', 1)
            ->where('estudiantes.data.0.id', $estRetirado->id)
        );

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.index', ['estado' => 'salidas']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filtros.estado', 'salidas')
            ->has('estudiantes.data', 2)
        );

    // 4. Situacion "vigentes" (Todos menos los anulados) devuelve los 4 validos
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.matriculas.index', ['estado' => 'vigentes']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('matriculas.data', 4)
        );

    // 5. Nomina Excel respeta grado, seccion, situacion ('salidas') y condicion ('traslado') y muestra el encabezado aplicado
    $excelResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.nominas.exportar.excel', [
            'anio_escolar_id' => $this->anioActivo->id,
            'grado_id' => $this->grado2->id,
            'seccion_id' => $this->sec2B->id,
            'estado' => 'salidas',
            'tipo' => 'traslado',
        ]));

    $excelResp->assertOk();
    expect((string) $excelResp->headers->get('content-disposition'))
        ->toContain('salidas')
        ->toContain('traslado');

    $rutaExcel = $excelResp->baseResponse->getFile()->getPathname();
    $hoja = IOFactory::load($rutaExcel)->getActiveSheet();
    expect((string) $hoja->getCell('A2')->getValue())
        ->toContain('2do B')
        ->toContain('Situación: Trasladados y retirados')
        ->toContain('Condición: Traslado externo')
        ->toContain('Total estudiantes: 1')
        ->and((string) $hoja->getCell('H5')->getValue())->toBe('Carpio')
        ->and((string) $hoja->getCell('H6')->getValue())->toBe('');

    // 5. Nomina PDF respeta los filtros seleccionados
    $pdfResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.nominas.exportar.pdf', [
            'anio_escolar_id' => $this->anioActivo->id,
            'grado_id' => $this->grado2->id,
            'estado' => 'vigentes',
            'tipo' => 'ratificacion',
        ]));

    $pdfResp->assertOk();
    expect((string) $pdfResp->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($pdfResp->getContent(), 0, 4))->toBe('%PDF')
        ->and((string) $pdfResp->headers->get('content-disposition'))->toContain('vigentes')
        ->and((string) $pdfResp->headers->get('content-disposition'))->toContain('ratificacion');
});

it('filtra derivaciones por estado derivados y rango de fechas y exporta reporte en PDF con cargo fisico y en Excel', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 1,
        'fecha_ingreso' => '2026-03-05',
        'documento' => 'FUT 0101',
        'interesado_texto' => 'Asociación de Padres',
        'tipo_documento' => 'FUT',
        'asunto' => 'Uso de patio institucional',
        'destino' => 'Dirección',
        'fecha_derivacion' => '2026-03-06',
    ]);

    DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 2,
        'fecha_ingreso' => '2026-04-12',
        'documento' => 'Oficio 045-UGEL',
        'interesado_texto' => 'UGEL Arequipa Norte',
        'tipo_documento' => 'Oficio',
        'asunto' => 'Supervisión pedagógica',
        'destino' => 'Subdirección de Talleres',
        'fecha_derivacion' => '2026-04-13',
    ]);

    DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 3,
        'fecha_ingreso' => '2026-04-15',
        'documento' => 'FUT 0205',
        'interesado_texto' => 'Ciudadano solicitante',
        'tipo_documento' => 'FUT',
        'asunto' => 'Constancia de vacante',
    ]);

    DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 4,
        'fecha_ingreso' => '2026-04-18',
        'documento' => 'FUT 0210',
        'interesado_texto' => 'Duplicado',
        'tipo_documento' => 'FUT',
        'asunto' => 'Trámite duplicado',
        'destino' => 'Dirección',
        'fecha_derivacion' => '2026-04-18',
        'anulado_por' => $this->usuario->id,
        'anulado_en' => now(),
        'motivo_anulacion' => 'Duplicado en mesa de partes',
    ]);

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.derivaciones.index', ['estado' => 'derivados']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('filtros.estado', 'derivados')
            ->has('derivaciones.data', 2)
        );

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.derivaciones.index', [
            'estado' => 'derivados',
            'fecha_desde' => '2026-04-01',
            'fecha_hasta' => '2026-04-30',
        ]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('derivaciones.data', 1)
            ->where('derivaciones.data.0.numero', 2)
        );

    $excelResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.derivaciones.exportar.excel', [
            'estado' => 'derivados',
            'fecha_desde' => '2026-04-01',
            'fecha_hasta' => '2026-04-30',
            'buscar' => 'UGEL',
        ]));

    $excelResp->assertOk();
    $hoja = IOFactory::load($excelResp->baseResponse->getFile()->getPathname())->getActiveSheet();
    expect((string) $hoja->getCell('A2')->getValue())
        ->toContain('Solo derivados / despachados')
        ->toContain('Del 2026-04-01 al 2026-04-30')
        ->toContain('UGEL')
        ->toContain('Total registros: 1')
        ->and((string) $hoja->getCell('L4')->getValue())->toContain('Recepción / Firma')
        ->and((string) $hoja->getCell('D5')->getValue())->toBe('Oficio 045-UGEL')
        ->and((string) $hoja->getCell('D6')->getValue())->toBe('');

    $pdfResp = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.derivaciones.exportar.pdf', [
            'estado' => 'derivados',
            'fecha_desde' => '2026-04-01',
            'fecha_hasta' => '2026-04-30',
        ]));

    $pdfResp->assertOk();
    expect((string) $pdfResp->headers->get('content-type'))->toContain('application/pdf')
        ->and(substr($pdfResp->getContent(), 0, 4))->toBe('%PDF');

    $this->actingAs($this->usuario)
        ->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioActivo->id])
        ->get(route('oficina.derivaciones.exportar.pdf'))
        ->assertForbidden();

    $this->actingAs($this->usuario)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anioActivo->id])
        ->get(route('oficina.derivaciones.exportar.excel'))
        ->assertForbidden();
});

it('descarga la Ficha de Padron del Estudiante individual en PDF con su historial y bloquea a roles sin permiso', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $apoderado = Apoderado::create([
        'apellidos' => 'Paredes Gómez',
        'nombres' => 'Carmen',
        'tipo_documento' => 'dni',
        'numero_documento' => '41002233',
        'telefono' => '959444555',
    ]);

    $est1 = Estudiante::create([
        'apellido_paterno' => 'Flores',
        'apellido_materno' => 'Paredes',
        'nombres' => 'Gabriela',
        'tipo_documento' => 'dni',
        'numero_documento' => '76554433',
        'codigo_siagie' => '20250011223344',
        'direccion' => 'Av. Goyeneche 320',
        'apoderado_id' => $apoderado->id,
        'estado' => 'activo',
    ]);
    Matricula::create([
        'estudiante_id' => $est1->id,
        'anio_escolar_id' => $this->anioAnterior->id,
        'seccion_id' => $this->sec1A2025->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2025-03-04',
    ]);
    Matricula::create([
        'estudiante_id' => $est1->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2B->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-02',
    ]);

    $estSinDoc = Estudiante::create([
        'apellido_paterno' => 'Zúñiga',
        'nombres' => 'Valeria',
        'estado' => 'activo',
    ]);

    // 1. Ficha individual con documento
    $respInd = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.ficha.pdf', $est1->id));

    $respInd->assertOk();
    expect((string) $respInd->headers->get('content-type'))->toContain('application/pdf')
        ->and((string) $respInd->headers->get('content-disposition'))->toContain('ficha_padron_76554433_flores_paredes_gabriela.pdf')
        ->and(substr($respInd->getContent(), 0, 4))->toBe('%PDF');

    // 2. Ficha individual sin documento (usa id interno en el nombre de archivo)
    $respSinDoc = $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.ficha.pdf', $estSinDoc->id));

    $respSinDoc->assertOk();
    expect((string) $respSinDoc->headers->get('content-disposition'))
        ->toContain("ficha_padron_id_{$estSinDoc->id}_zuniga_valeria.pdf");

    // 3. Bloquea la descarga a roles sin permiso de matricula
    foreach ([Permisos::ROL_SUBDIRECTORA, Permisos::ROL_JEFE_TALLER, Permisos::ROL_ADMIN] as $rolSinPermiso) {
        $this->actingAs($this->usuario)
            ->withSession(['rol_activo' => $rolSinPermiso, 'anio_escolar_id' => $this->anioActivo->id])
            ->get(route('oficina.estudiantes.ficha.pdf', $est1->id))
            ->assertForbidden();
    }
});

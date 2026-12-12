<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Services\ModulosFormativosService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;

uses(RefreshDatabase::class);

it('genera organicamente la nomina activa de un Modulo Formativo por Taller y Grado excluyendo trasladados/retirados y la exporta en Excel y PDF', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $anio2026 = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $sec1A = Seccion::create([
        'anio_escolar_id' => $anio2026->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $sec1B = Seccion::create([
        'anio_escolar_id' => $anio2026->id,
        'grado_id' => $grado1->id,
        'letra' => 'B',
        'activo' => true,
    ]);

    $tallerComp = Taller::query()->where('codigo', 'COMP')->first()
        ?? Taller::create(['codigo' => 'COMP', 'nombre' => 'Computación e Informática', 'activo' => true]);
    $tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();

    $moduloComp1ro = ModuloFormativo::create([
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerComp->id,
        'grado_id' => $grado1->id,
        'nombre' => 'Ofimática Básica',
        'descripcion' => 'Procesador de textos y hojas de cálculo',
        'activo' => true,
    ]);

    // Estudiante 1: Activo en 1ro A · Computacion + codigo SIAGIE con ceros iniciales
    $est1 = Estudiante::create([
        'apellido_paterno' => 'Álvarez',
        'apellido_materno' => 'Mamani',
        'nombres' => 'Lucía Fernanda',
        'tipo_documento' => 'dni',
        'numero_documento' => '04556677',
        'codigo_siagie' => '00260011223344',
    ]);
    $mat1 = Matricula::create([
        'estudiante_id' => $est1->id,
        'anio_escolar_id' => $anio2026->id,
        'seccion_id' => $sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat1->id,
        'estudiante_id' => $est1->id,
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerComp->id,
        'origen' => 'primera_asignacion',
    ]);

    // Estudiante 2: Activo en 1ro B · Computacion (mismo taller y grado, otra seccion)
    $est2 = Estudiante::create([
        'apellido_paterno' => 'Benavides',
        'apellido_materno' => 'Rojas',
        'nombres' => 'Sebastián',
        'tipo_documento' => 'dni',
        'numero_documento' => '75991122',
    ]);
    $mat2 = Matricula::create([
        'estudiante_id' => $est2->id,
        'anio_escolar_id' => $anio2026->id,
        'seccion_id' => $sec1B->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat2->id,
        'estudiante_id' => $est2->id,
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerComp->id,
        'origen' => 'primera_asignacion',
    ]);

    // Estudiante 3: TRASLADADO en Computacion -> NO debe figurar en la nomina activa del modulo
    $estTrasladado = Estudiante::create([
        'apellido_paterno' => 'Zúñiga',
        'apellido_materno' => 'Paredes',
        'nombres' => 'Mateo',
        'tipo_documento' => 'ce',
        'numero_documento' => '001928374',
        'codigo_siagie' => '00998877665544',
    ]);
    $matTrasladado = Matricula::create([
        'estudiante_id' => $estTrasladado->id,
        'anio_escolar_id' => $anio2026->id,
        'seccion_id' => $sec1A->id,
        'tipo' => 'traslado',
        'estado' => 'trasladado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $matTrasladado->id,
        'estudiante_id' => $estTrasladado->id,
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerComp->id,
        'origen' => 'primera_asignacion',
    ]);

    // Estudiante 4: Activo en 1ro A pero en OTRO taller (Carpinteria) -> NO debe figurar en Computacion
    $estOtroTaller = Estudiante::create([
        'apellido_paterno' => 'Cáceres',
        'apellido_materno' => 'Quispe',
        'nombres' => 'Diego',
        'tipo_documento' => 'dni',
        'numero_documento' => '75889900',
    ]);
    $mat4 = Matricula::create([
        'estudiante_id' => $estOtroTaller->id,
        'anio_escolar_id' => $anio2026->id,
        'seccion_id' => $sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat4->id,
        'estudiante_id' => $estOtroTaller->id,
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerCarp->id,
        'origen' => 'primera_asignacion',
    ]);

    // 1. Vista del listado de Modulos (/talleres/modulos) con conteo exacto de estudiantes activos (2)
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $anio2026->id,
        ])
        ->get(route('talleres.modulos.index', ['taller_id' => $tallerComp->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('GestionTalleres/Modulos/Index')
            ->has('modulosFormativos', 1)
            ->where('modulosFormativos.0.id', $moduloComp1ro->id)
            ->where('modulosFormativos.0.estudiantes_activos_count', 2)
        );

    // 2. Vista de la nomina organica del Modulo (/talleres/modulos/{modulo}) con todas las secciones y filtrada por 1ro A
    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $anio2026->id,
        ])
        ->get(route('talleres.modulos.show', $moduloComp1ro->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('GestionTalleres/Modulos/Show')
            ->has('estudiantes', 2)
            ->where('estudiantes.0.apellido_paterno', 'ÁLVAREZ')
            ->where('estudiantes.0.seccion', 'A')
            ->where('estudiantes.1.apellido_paterno', 'BENAVIDES')
            ->where('estudiantes.1.seccion', 'B')
        );

    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $anio2026->id,
        ])
        ->get(route('talleres.modulos.show', ['modulo' => $moduloComp1ro->id, 'seccion_id' => $sec1A->id]))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('estudiantes', 1)
            ->where('estudiantes.0.apellido_paterno', 'ÁLVAREZ')
        );

    // 3. Descarga en Excel verificando ceros a la izquierda en SIAGIE y exclusion de trasladados/otros talleres
    $respExcel = $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $anio2026->id,
        ])
        ->get(route('talleres.modulos.exportar.excel', [
            'modulo' => $moduloComp1ro->id,
            'seccion_id' => $sec1A->id,
        ]));

    $respExcel->assertOk();
    expect($respExcel->headers->get('content-disposition'))->toContain('nomina_modulo_');

    $rutaRealExcel = $respExcel->baseResponse->getFile()->getPathname();
    $spreadsheet = IOFactory::load($rutaRealExcel);
    $sheet = $spreadsheet->getActiveSheet();
    $matriz = $sheet->toArray(null, false, false, false);

    $textoPlanoExcel = json_encode($matriz, JSON_UNESCAPED_UNICODE) ?: '';
    expect($textoPlanoExcel)
        ->toContain('0636019-0')
        ->toContain('POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA')
        ->toContain('Ofimática Básica')
        ->toContain('ÁLVAREZ')
        ->not->toContain('ZÚÑIGA')
        ->not->toContain('CÁCERES')
        ->not->toContain('SEXO')
        ->not->toContain('FECHA DE NACIMIENTO');

    expect($sheet->getCell('D6')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and((string) $sheet->getCell('D6')->getValue())->toBe('00260011223344')
        ->and($sheet->getCell('C6')->getDataType())->toBe(DataType::TYPE_STRING)
        ->and((string) $sheet->getCell('C6')->getValue())->toBe('04556677');

    // 4. Descarga en PDF de la nomina del modulo
    $datosModulo = app(ModulosFormativosService::class)->construirNominaDeModulo($moduloComp1ro, [
        'seccion_id' => (string) $sec1A->id,
    ]);
    $htmlPdf = view('gestion_talleres::pdf.nomina_especialidad', ['nomina' => $datosModulo['nomina_exportable']])->render();

    expect($htmlPdf)
        ->toContain('0636019-0')
        ->toContain('Ofimática Básica')
        ->toContain('ÁLVAREZ')
        ->not->toContain('ZÚÑIGA');

    $this->actingAs($admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $anio2026->id,
        ])
        ->get(route('talleres.modulos.exportar.pdf', $moduloComp1ro->id))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('bloquea con 403 al Jefe de Taller, Oficinista y Administrador en las rutas de Modulos y Conceptos', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $anio2026 = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();

    $modulo = ModuloFormativo::create([
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerCarp->id,
        'grado_id' => $grado1->id,
        'nombre' => 'Ebanistería Inicial',
        'activo' => true,
    ]);

    AsignacionJefeTaller::create([
        'anio_escolar_id' => $anio2026->id,
        'taller_id' => $tallerCarp->id,
        'usuario_id' => $admin->id,
        'fecha_inicio' => '2026-03-01',
    ]);

    $rolesNoAutorizados = [
        Permisos::ROL_JEFE_TALLER,
        Permisos::ROL_OFICINISTA,
        Permisos::ROL_ADMIN,
    ];

    foreach ($rolesNoAutorizados as $rol) {
        $sesion = [
            'rol_activo' => $rol,
            'anio_escolar_id' => $anio2026->id,
        ];

        $this->actingAs($admin)->withSession($sesion)
            ->get(route('talleres.modulos.index'))
            ->assertForbidden();

        $this->actingAs($admin)->withSession($sesion)
            ->get(route('talleres.modulos.show', $modulo->id))
            ->assertForbidden();

        $this->actingAs($admin)->withSession($sesion)
            ->get(route('talleres.modulos.exportar.excel', $modulo->id))
            ->assertForbidden();

        $this->actingAs($admin)->withSession($sesion)
            ->get(route('talleres.modulos.exportar.pdf', $modulo->id))
            ->assertForbidden();

        $this->actingAs($admin)->withSession($sesion)
            ->get(route('talleres.conceptos.index'))
            ->assertForbidden();
    }
});

it('permite a la Subdirectora consultar y exportar la nomina de un Modulo Formativo en un anio escolar cerrado', function () {
    $this->seed(DatabaseSeeder::class);

    $admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $anioCerrado = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-22',
    ]);

    $grado3 = Grado::query()->where('numero', 3)->firstOrFail();
    $sec3B = Seccion::create([
        'anio_escolar_id' => $anioCerrado->id,
        'grado_id' => $grado3->id,
        'letra' => 'B',
        'activo' => true,
    ]);
    $tallerElec = Taller::query()->where('codigo', 'ELEC')->first()
        ?? Taller::create(['codigo' => 'ELEC', 'nombre' => 'Electricidad', 'activo' => true]);

    $modulo = ModuloFormativo::create([
        'anio_escolar_id' => $anioCerrado->id,
        'taller_id' => $tallerElec->id,
        'grado_id' => $grado3->id,
        'nombre' => 'Instalaciones Eléctricas Domiciliarias',
        'activo' => true,
    ]);

    $est = Estudiante::create([
        'apellido_paterno' => 'Mendoza',
        'apellido_materno' => 'Salas',
        'nombres' => 'Valeria',
        'tipo_documento' => 'dni',
        'numero_documento' => '76112233',
        'codigo_siagie' => '20250011223344',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $anioCerrado->id,
        'seccion_id' => $sec3B->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $anioCerrado->id,
        'taller_id' => $tallerElec->id,
        'origen' => 'heredado',
    ]);

    $sesionCerrada = [
        'rol_activo' => Permisos::ROL_SUBDIRECTORA,
        'anio_escolar_id' => $anioCerrado->id,
    ];

    $this->actingAs($admin)->withSession($sesionCerrada)
        ->get(route('talleres.modulos.show', $modulo->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('anioSeleccionado.anio', 2025)
            ->where('anioSeleccionado.estado', 'cerrado')
            ->has('estudiantes', 1)
        );

    $this->actingAs($admin)->withSession($sesionCerrada)
        ->get(route('talleres.modulos.exportar.excel', $modulo->id))
        ->assertOk();

    $this->actingAs($admin)->withSession($sesionCerrada)
        ->get(route('talleres.modulos.exportar.pdf', $modulo->id))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('deja la base de datos en entorno local solo con admin, los 5 grados base y el catalogo real de 10 talleres, y soporta 0 anios en las vistas principales', function () {
    $entornoOriginal = app()->environment();

    try {
        app()->detectEnvironment(fn () => 'local');
        $this->seed(DatabaseSeeder::class);
    } finally {
        app()->detectEnvironment(fn () => (string) $entornoOriginal);
    }

    expect(DB::table('usuarios')->count())->toBe(1)
        ->and(DB::table('grados')->count())->toBe(5)
        ->and(DB::table('anios_escolares')->count())->toBe(0)
        ->and(DB::table('secciones')->count())->toBe(0)
        // Nueva regla: el catalogo real de talleres se siembra en todos los entornos.
        ->and(DB::table('talleres')->count())->toBe(10)
        ->and(DB::table('estudiantes')->count())->toBe(0)
        ->and(DB::table('matriculas')->count())->toBe(0)
        ->and(DB::table('inscripciones_taller')->count())->toBe(0)
        ->and(DB::table('pagos_estudiante')->count())->toBe(0);

    $admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();

    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get(route('administracion.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get(route('administracion.estructura.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get(route('administracion.talleres.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->get(route('personal.index'))->assertOk();

    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->get(route('oficina.index'))->assertOk();

    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA])
        ->get(route('talleres.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA])
        ->get(route('talleres.conceptos.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA])
        ->get(route('talleres.modulos.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA])
        ->get(route('talleres.trasladados-retirados.index'))->assertOk();
    $this->actingAs($admin)->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA])
        ->get(route('talleres.importar.index'))->assertOk();
});

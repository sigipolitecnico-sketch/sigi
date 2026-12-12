<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\DirectorioUsuariosService;
use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Services\DirectorioPersonalService;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Services\DerivacionDocumentosService;
use App\Modules\OficinaMatricula\Services\DirectorioMatriculaService;
use App\Modules\OficinaMatricula\Services\GuardarApoderadoService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
});

it('registra en pg_indexes todos los indices GIN pg_trgm y B-Tree de los modulos Personal, Administracion, OficinaMatricula y GestionTalleres', function () {
    $extensionActiva = DB::table('pg_extension')->where('extname', 'pg_trgm')->exists();
    expect($extensionActiva)->toBeTrue();

    $indicesPorTabla = DB::table('pg_indexes')
        ->where('schemaname', 'public')
        ->get(['tablename', 'indexname', 'indexdef'])
        ->groupBy('tablename')
        ->map(fn ($filas) => $filas->keyBy('indexname'));

    // 1. GestionPersonal (personal)
    $personalIdx = $indicesPorTabla->get('personal');
    expect($personalIdx->keys()->all())->toContain(
        'idx_personal_trgm_dni',
        'idx_personal_trgm_apellido_paterno',
        'idx_personal_trgm_apellido_materno',
        'idx_personal_trgm_nombres',
        'idx_personal_trgm_cargo',
        'idx_personal_trgm_especialidad',
        'idx_personal_trgm_nombre_completo',
        'idx_personal_trgm_nombres_apellidos',
    );
    expect($personalIdx->get('idx_personal_trgm_nombre_completo')->indexdef)->toContain('gin_trgm_ops');
    expect($personalIdx->get('idx_personal_trgm_nombres_apellidos')->indexdef)->toContain('gin_trgm_ops');

    // 2. Administracion (usuarios, talleres)
    expect($indicesPorTabla->get('usuarios')->keys()->all())->toContain('idx_usuarios_trgm_usuario');
    expect($indicesPorTabla->get('usuarios')->get('idx_usuarios_trgm_usuario')->indexdef)->toContain('gin_trgm_ops');

    expect($indicesPorTabla->get('talleres')->keys()->all())->toContain(
        'idx_talleres_trgm_codigo',
        'idx_talleres_trgm_nombre',
    );

    // 3. OficinaMatricula (estudiantes, apoderados, derivacion_documentos, matriculas)
    expect($indicesPorTabla->get('estudiantes')->keys()->all())->toContain(
        'idx_estudiantes_trgm_numero_documento',
        'idx_estudiantes_trgm_codigo_siagie',
        'idx_estudiantes_trgm_apellido_paterno',
        'idx_estudiantes_trgm_apellido_materno',
        'idx_estudiantes_trgm_nombres',
        'idx_estudiantes_trgm_nombre_completo',
    );
    expect($indicesPorTabla->get('estudiantes')->get('idx_estudiantes_trgm_nombre_completo')->indexdef)->toContain('gin_trgm_ops');

    expect($indicesPorTabla->get('apoderados')->keys()->all())->toContain(
        'idx_apoderados_trgm_numero_documento',
        'idx_apoderados_trgm_apellidos',
        'idx_apoderados_trgm_nombres',
    );

    expect($indicesPorTabla->get('derivacion_documentos')->keys()->all())->toContain(
        'idx_derivaciones_trgm_documento',
        'idx_derivaciones_trgm_tipo_documento',
        'idx_derivaciones_trgm_asunto',
        'idx_derivaciones_trgm_destino',
        'idx_derivaciones_trgm_interesado_texto',
        'idx_derivaciones_interesado_personal_id',
        'idx_derivaciones_interesado_apoderado_id',
        'idx_derivaciones_anio_fecha_derivacion',
    );

    expect($indicesPorTabla->get('matriculas')->keys()->all())->toContain('idx_matriculas_anio_estado');

    // 4. GestionTalleres (pagos_estudiante)
    $pagosIdx = $indicesPorTabla->get('pagos_estudiante');
    expect($pagosIdx->keys()->all())->toContain('idx_pagos_estudiante_trgm_voucher_numero');
    expect($pagosIdx->get('idx_pagos_estudiante_trgm_voucher_numero')->indexdef)
        ->toContain('gin_trgm_ops')
        ->toContain('IS NOT NULL');
});

it('ejecuta busquedas exactas con indices GIN trgm por nombre completo concatenado, apellidos parciales, documentos, asuntos de derivacion y vouchers', function () {
    // --- GestionPersonal y Administracion ---
    $docente = Personal::create([
        'nombres' => 'Roberto Carlos',
        'apellido_paterno' => 'Huamán',
        'apellido_materno' => 'Villanueva',
        'dni' => '43987654',
        'cargo' => 'Jefe de Laboratorio',
        'especialidad' => 'Mecatrónica Automotriz',
        'condicion_laboral' => 'nombrado',
        'activo' => true,
    ]);

    $usuarioDocente = Usuario::create([
        'personal_id' => $docente->id,
        'usuario' => 'rhuaman.mec',
        'password' => 'ClaveSegura2026',
        'activo' => true,
    ]);

    $directorioPersonal = app(DirectorioPersonalService::class);
    $personalLookup = app(PersonalLookupService::class);
    $directorioUsuarios = app(DirectorioUsuariosService::class);

    // Nombre completo concatenado (Apellidos + Nombres y Nombres + Apellidos), apellido parcial, DNI y especialidad
    expect($directorioPersonal->listar(['buscar' => 'Huamán Villanueva Roberto'])->pluck('id')->all())
        ->toBe([$docente->id]);
    expect($directorioPersonal->listar(['buscar' => 'Villanue'])->pluck('id')->all())
        ->toBe([$docente->id]);
    expect($directorioPersonal->listar(['buscar' => '98765'])->pluck('id')->all())
        ->toBe([$docente->id]);
    expect($directorioPersonal->listar(['buscar' => 'Mecatrónica'])->pluck('id')->all())
        ->toBe([$docente->id]);

    expect(collect($personalLookup->buscar('Roberto Carlos Huamán Villanueva'))->pluck('id')->all())
        ->toBe([$docente->id]);
    expect(collect($personalLookup->buscar('Huamán Villanueva Roberto'))->pluck('id')->all())
        ->toBe([$docente->id]);

    expect($directorioUsuarios->listar(['buscar' => 'uaman.me'])->pluck('id')->all())
        ->toBe([$usuarioDocente->id]);

    $tallerEspecial = Taller::create([
        'codigo' => 'MECA-99',
        'nombre' => 'Mecatrónica Industrial Avanzada',
        'activo' => true,
    ]);
    expect(Taller::query()->where('codigo', 'ILIKE', '%ECA-9%')->pluck('id')->all())
        ->toBe([$tallerEspecial->id]);
    expect(Taller::query()->where('nombre', 'ILIKE', '%Industrial Avanz%')->pluck('id')->all())
        ->toBe([$tallerEspecial->id]);

    // --- OficinaMatricula ---
    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $seccion1A = Seccion::query()->firstOrCreate(
        [
            'anio_escolar_id' => $this->anioActivo->id,
            'grado_id' => $grado1->id,
            'letra' => 'A',
        ],
        ['activo' => true],
    );

    $apoderado = Apoderado::create([
        'apellidos' => 'Valdivia Carpio',
        'nombres' => 'Patricia Elena',
        'tipo_documento' => 'ce',
        'numero_documento' => 'CE99887766',
        'telefono' => '959888777',
        'activo' => true,
    ]);

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Bustamante',
        'apellido_materno' => 'Valdivia',
        'nombres' => 'Valentina Sofía',
        'tipo_documento' => 'dni',
        'numero_documento' => '78945612',
        'codigo_siagie' => '20269988776655',
        'apoderado_id' => $apoderado->id,
        'estado' => 'activo',
    ]);

    $matricula = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $seccion1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-04',
    ]);

    $directorioMatricula = app(DirectorioMatriculaService::class);
    $apoderadoService = app(GuardarApoderadoService::class);
    $derivacionService = app(DerivacionDocumentosService::class);

    foreach (['Bustamante Valdivia Valentina', 'stamante', '789456', '2026998877'] as $termino) {
        $idsMatriculas = collect($directorioMatricula->listarMatriculas($this->anioActivo->id, ['buscar' => $termino])->items())
            ->pluck('id')
            ->all();
        expect($idsMatriculas)->toBe([$matricula->id]);

        $idsPadron = collect($directorioMatricula->listarEstudiantesPadron(['buscar' => $termino], $this->anioActivo->id)->items())
            ->pluck('id')
            ->all();
        expect($idsPadron)->toBe([$estudiante->id]);

    }

    expect(collect($apoderadoService->buscar('CE9988'))->pluck('id')->all())->toBe([$apoderado->id]);
    expect(collect($apoderadoService->buscar('divia Carp'))->pluck('id')->all())->toBe([$apoderado->id]);

    $derivacion = DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 77,
        'fecha_ingreso' => '2026-05-10',
        'documento' => 'OFICIO-UGEL-2026-8841',
        'interesado_apoderado_id' => $apoderado->id,
        'tipo_documento' => 'Oficio Múltiple',
        'asunto' => 'Convalidación extraordinaria de certificados técnicos',
        'destino' => 'Subdirección de Formación Técnica',
        'fecha_derivacion' => '2026-05-11',
    ]);

    foreach (['extraordinaria de certificados', 'UGEL-2026-8841', 'Formación Técnica', 'Valdivia'] as $filtroDerivacion) {
        $idsDerivaciones = collect($derivacionService->listar($this->anioActivo->id, ['buscar' => $filtroDerivacion])->items())
            ->pluck('id')
            ->all();
        expect($idsDerivaciones)->toBe([$derivacion->id]);
    }

    // --- GestionTalleres (vouchers en pagos_estudiante) ---
    $concepto = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $tallerEspecial->id,
        'nombre' => 'Insumos de Laboratorio',
        'monto' => 45.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $inscripcion = InscripcionTaller::create([
        'matricula_id' => $matricula->id,
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $tallerEspecial->id,
        'origen' => 'primera_asignacion',
        'fecha_asignacion' => '2026-03-05',
    ]);

    $pagoConVoucher = PagoEstudiante::create([
        'inscripcion_id' => $inscripcion->id,
        'concepto_pago_id' => $concepto->id,
        'monto' => 45.00,
        'estado' => 'pagado',
        'voucher_numero' => 'BN-2026-994411',
        'voucher_fecha' => '2026-04-15',
        'monto_pagado' => 45.00,
    ]);

    $pagosEncontrados = PagoEstudiante::query()
        ->whereNotNull('voucher_numero')
        ->where('voucher_numero', 'ILIKE', '%2026-9944%')
        ->pluck('id')
        ->all();

    expect($pagosEncontrados)->toBe([$pagoConVoucher->id]);

    // Comprobar que el planificador de PostgreSQL utiliza Bitmap Index Scan sobre los indices GIN trgm (sin Seq Scan)
    DB::statement('SET LOCAL enable_seqscan = off');

    $planEstudiantes = collect(DB::select(
        "EXPLAIN SELECT id FROM estudiantes WHERE (COALESCE(apellido_paterno, '') || ' ' || COALESCE(apellido_materno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
        ['%Bustamante Valdivia%'],
    ))->map(fn ($f) => $f->{'QUERY PLAN'})->implode("\n");

    $planVouchers = collect(DB::select(
        'EXPLAIN SELECT id FROM pagos_estudiante WHERE voucher_numero IS NOT NULL AND voucher_numero ILIKE ?',
        ['%2026-9944%'],
    ))->map(fn ($f) => $f->{'QUERY PLAN'})->implode("\n");

    expect($planEstudiantes)->toContain('idx_estudiantes_trgm_nombre_completo');
    expect($planVouchers)->toContain('idx_pagos_estudiante_trgm_voucher_numero');
});

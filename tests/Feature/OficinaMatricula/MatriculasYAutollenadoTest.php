<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\OficinaMatricula\Events\EstudianteMatriculado;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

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

    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();
    $grado3 = Grado::query()->where('numero', 3)->firstOrFail();

    $this->seccion2BPrev = Seccion::create([
        'anio_escolar_id' => $this->anioAnterior->id,
        'grado_id' => $grado2->id,
        'letra' => 'B',
        'activo' => true,
    ]);
    $this->seccion3AActual = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado3->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->seccion3BActual = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado3->id,
        'letra' => 'B',
        'activo' => true,
    ]);
});

it('prohibe doble matricula activa en el mismo anio escolar y ya no permite anular matriculas', function () {
    Event::fake([EstudianteMatriculado::class]);

    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Choque',
        'apellido_materno' => 'Medina',
        'nombres' => 'Diego',
        'tipo_documento' => 'dni',
        'numero_documento' => '76112233',
        'estado' => 'activo',
    ]);

    $datos = [
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->seccion3AActual->id,
        'tipo' => 'ratificacion',
        'fecha_matricula' => '2026-03-01',
        'apellido_paterno' => 'Choque',
        'apellido_materno' => 'Medina',
        'nombres' => 'Diego',
        'tipo_documento' => 'dni',
        'numero_documento' => '76112233',
    ];

    $this->actingAs($this->usuario)->withSession($sesion)
        ->post(route('oficina.matriculas.store'), $datos)
        ->assertRedirect(route('oficina.index'));

    $primera = Matricula::query()->where('estudiante_id', $estudiante->id)->firstOrFail();

    // Segunda matricula en el mismo anio: RECHAZADA
    $this->actingAs($this->usuario)->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [...$datos, 'seccion_id' => $this->seccion3BActual->id])
        ->assertSessionHasErrors('estudiante_id');

    expect(Matricula::query()->where('estudiante_id', $estudiante->id)->count())->toBe(1);

    // La anulacion de matriculas fue retirada: la ruta ya no existe
    expect(Route::has('oficina.matriculas.anular'))->toBeFalse();
    $this->actingAs($this->usuario)->withSession($sesion)
        ->post("/oficina/matriculas/{$primera->id}/anular", ['motivo' => 'x'])
        ->assertNotFound();
    expect($primera->fresh()->estado)->toBe('matriculado');

    // La Ratificacion tambien fue retirada
    $this->actingAs($this->usuario)->withSession($sesion)->get('/oficina/ratificacion')->assertNotFound();
});

it('autollena Nueva matricula por documento o SIAGIE con datos ya registrados, sugiere grado siguiente y actualiza la misma ficha sin duplicar', function () {
    Event::fake([EstudianteMatriculado::class]);

    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $apoderado = Apoderado::create([
        'apellidos' => 'Cáceres Nina',
        'nombres' => 'Juana',
        'tipo_documento' => 'dni',
        'numero_documento' => '42110022',
        'telefono' => '959100200',
    ]);

    $alumnoAntiguo = Estudiante::create([
        'apellido_paterno' => 'Mamani',
        'apellido_materno' => 'Cáceres',
        'nombres' => 'Camila',
        'tipo_documento' => 'dni',
        'numero_documento' => '77001122',
        'codigo_siagie' => '20250088776655',
        'apoderado_id' => $apoderado->id,
        'direccion' => 'Calle Antigua 100',
        'estado' => 'activo',
    ]);

    Matricula::create([
        'estudiante_id' => $alumnoAntiguo->id,
        'anio_escolar_id' => $this->anioAnterior->id,
        'seccion_id' => $this->seccion2BPrev->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2025-03-04',
    ]);

    // Por DNI y por SIAGIE trae la ficha, el apoderado y sugiere 3ro B (2026)
    foreach ([['numero_documento' => '77001122'], ['codigo_siagie' => '20250088776655']] as $consulta) {
        $this->actingAs($this->usuario)->withSession($sesion)
            ->getJson(route('oficina.matriculas.autollenado', $consulta))
            ->assertOk()
            ->assertJsonPath('encontrado', true)
            ->assertJsonPath('estudiante.id', $alumnoAntiguo->id)
            ->assertJsonPath('estudiante.direccion', 'Calle Antigua 100')
            ->assertJsonPath('estudiante.apoderado.telefono', '959100200')
            ->assertJsonPath('estudiante.ultima_matricula.letra', 'B')
            ->assertJsonPath('estudiante.grado_sugerido_numero', 3)
            ->assertJsonPath('estudiante.seccion_sugerida_id', $this->seccion3BActual->id)
            ->assertJsonPath('estudiante.ya_matriculado_en_anio', false)
            ->assertJsonPath('estudiante.curso_quinto', false);
    }

    // Documento inexistente: no encuentra (se llena a mano)
    $this->actingAs($this->usuario)->withSession($sesion)
        ->getJson(route('oficina.matriculas.autollenado', ['numero_documento' => '70000000']))
        ->assertOk()
        ->assertJsonPath('encontrado', false)
        ->assertJsonPath('estudiante', null);

    // Documento de un alumno y SIAGIE de otro: avisa
    Estudiante::create(['apellido_paterno' => 'Otro', 'nombres' => 'Alumno', 'tipo_documento' => 'dni', 'numero_documento' => '71112222', 'estado' => 'activo']);
    $this->actingAs($this->usuario)->withSession($sesion)
        ->getJson(route('oficina.matriculas.autollenado', ['numero_documento' => '71112222', 'codigo_siagie' => '20250088776655']))
        ->assertOk()
        ->assertJsonPath('encontrado', false)
        ->assertJsonPath('error', 'El documento y el código SIAGIE pertenecen a dos estudiantes distintos. Revise los datos.');

    // Registrar la matricula con la ficha autollenada actualizando direccion y telefono
    $this->actingAs($this->usuario)->withSession($sesion)
        ->post(route('oficina.matriculas.store'), [
            'estudiante_id' => $alumnoAntiguo->id,
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion3BActual->id,
            'tipo' => 'ratificacion',
            'fecha_matricula' => '2026-02-25',
            'apellido_paterno' => 'Mamani',
            'apellido_materno' => 'Cáceres',
            'nombres' => 'Camila',
            'tipo_documento' => 'dni',
            'numero_documento' => '77001122',
            'codigo_siagie' => '20250088776655',
            'direccion' => 'Urb. Nueva Esperanza Mz D Lt 8',
            'apoderado_id' => $apoderado->id,
            'apoderado_apellidos' => 'Cáceres Nina',
            'apoderado_nombres' => 'Juana',
            'apoderado_tipo_documento' => 'dni',
            'apoderado_numero_documento' => '42110022',
            'apoderado_telefono' => '959777888',
        ])
        ->assertRedirect(route('oficina.index'));

    expect(Estudiante::query()->where('numero_documento', '77001122')->count())->toBe(1)
        ->and($alumnoAntiguo->fresh()->direccion)->toBe('Urb. Nueva Esperanza Mz D Lt 8')
        ->and($apoderado->fresh()->telefono)->toBe('959777888');

    Event::assertDispatched(EstudianteMatriculado::class, fn (EstudianteMatriculado $ev) => $ev->estudianteId === (int) $alumnoAntiguo->id
        && $ev->anioEscolarId === (int) $this->anioActivo->id
        && $ev->tipo === 'ratificacion');

    // Ya matriculado en 2026: el autollenado lo avisa
    $this->actingAs($this->usuario)->withSession($sesion)
        ->getJson(route('oficina.matriculas.autollenado', ['numero_documento' => '77001122']))
        ->assertJsonPath('estudiante.ya_matriculado_en_anio', true);

    // Solo quien puede matricular usa el autollenado
    $this->actingAs($this->usuario)
        ->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioActivo->id])
        ->getJson(route('oficina.matriculas.autollenado', ['numero_documento' => '77001122']))
        ->assertForbidden();
});

it('cambia matricula a trasladado o retirado con fecha y motivo y evalua permisos exclusivamente contra rol_activo', function () {
    $sesionOficina = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Zeballos',
        'nombres' => 'Andrés',
        'tipo_documento' => 'dni',
        'numero_documento' => '73556677',
        'estado' => 'activo',
    ]);

    $matricula = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->seccion3AActual->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-01',
    ]);

    $this->actingAs($this->usuario)
        ->withSession($sesionOficina)
        ->post(route('oficina.matriculas.estado', $matricula->id), [
            'estado' => 'trasladado',
            'fecha_salida' => '2026-07-15',
            'motivo' => 'R.D. 120-2026 traslado a otra institución educativa',
        ])
        ->assertRedirect();

    $matricula->refresh();
    $estudiante->refresh();

    expect($matricula->estado)->toBe('trasladado')
        ->and($estudiante->estado)->toBe('trasladado')
        ->and($estudiante->fecha_salida?->toDateString())->toBe('2026-07-15')
        ->and($estudiante->motivo_salida)->toContain('R.D. 120-2026');

    // Aunque admin tiene los 4 roles asignados, si rol_activo es administrador o jefe_taller NO puede entrar a Oficina
    $this->actingAs($this->usuario)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anioActivo->id])
        ->get(route('oficina.index'))
        ->assertForbidden();

    $this->actingAs($this->usuario)
        ->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioActivo->id])
        ->post(route('oficina.matriculas.store'), [])
        ->assertForbidden();
});

it('avisa en el autollenado cuando el alumno ya curso 5to en un anio anterior (egresado)', function () {
    $grado5 = Grado::query()->where('numero', 5)->firstOrFail();
    $sec5Prev = Seccion::create(['anio_escolar_id' => $this->anioAnterior->id, 'grado_id' => $grado5->id, 'letra' => 'A', 'activo' => true]);

    $egresado = Estudiante::create([
        'apellido_paterno' => 'Torres',
        'nombres' => 'Luis',
        'tipo_documento' => 'dni',
        'numero_documento' => '73334444',
        'estado' => 'activo',
    ]);
    Matricula::create([
        'estudiante_id' => $egresado->id,
        'anio_escolar_id' => $this->anioAnterior->id,
        'seccion_id' => $sec5Prev->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);

    $this->actingAs($this->usuario)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $this->anioActivo->id])
        ->getJson(route('oficina.matriculas.autollenado', ['numero_documento' => '73334444']))
        ->assertOk()
        ->assertJsonPath('encontrado', true)
        ->assertJsonPath('estudiante.curso_quinto', true)
        ->assertJsonPath('estudiante.ultima_matricula.grado_numero', 5);
});

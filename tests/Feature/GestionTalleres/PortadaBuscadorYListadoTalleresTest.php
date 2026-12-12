<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('muestra a la Subdirectora el buscador de alumnos en la portada, el listado de talleres en subpagina y abre directamente el perfil individual del alumno', function () {
    $this->seed(DatabaseSeeder::class);

    $anio = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();

    $sec1A = Seccion::create([
        'anio_escolar_id' => $anio->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $sec2A = Seccion::create([
        'anio_escolar_id' => $anio->id,
        'grado_id' => $grado2->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();

    $fichaSub = Personal::create(['nombres' => 'Patricia', 'apellido_paterno' => 'Medina', 'dni' => '41990011']);
    $subdirectora = Usuario::create([
        'personal_id' => $fichaSub->id,
        'usuario' => 'pmedina',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $subdirectora->assignRole(Permisos::ROL_SUBDIRECTORA);

    $fichaJefe = Personal::create(['nombres' => 'Hugo', 'apellido_paterno' => 'Ramos', 'dni' => '42990022']);
    $jefe = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'hramos',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $jefe->assignRole(Permisos::ROL_JEFE_TALLER);

    AsignacionJefeTaller::create([
        'anio_escolar_id' => $anio->id,
        'taller_id' => $tallerCarp->id,
        'usuario_id' => $jefe->id,
        'fecha_inicio' => '2026-03-01',
    ]);

    // Alumno con taller asignado
    $estConTaller = Estudiante::create([
        'apellido_paterno' => 'Quispe',
        'apellido_materno' => 'Mamani',
        'nombres' => 'Sebastián',
        'tipo_documento' => 'dni',
        'numero_documento' => '75110022',
    ]);
    $mat2 = Matricula::create([
        'estudiante_id' => $estConTaller->id,
        'anio_escolar_id' => $anio->id,
        'seccion_id' => $sec2A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat2->id,
        'estudiante_id' => $estConTaller->id,
        'anio_escolar_id' => $anio->id,
        'taller_id' => $tallerCarp->id,
        'origen' => 'heredado',
    ]);

    // Alumno recién matriculado de 1.º aún sin taller asignado
    $estSinTaller = Estudiante::create([
        'apellido_paterno' => 'Valdivia',
        'apellido_materno' => 'Flores',
        'nombres' => 'Ariana',
        'tipo_documento' => 'dni',
        'numero_documento' => '76220033',
    ]);
    Matricula::create([
        'estudiante_id' => $estSinTaller->id,
        'anio_escolar_id' => $anio->id,
        'seccion_id' => $sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);

    $sesionSub = [
        'rol_activo' => Permisos::ROL_SUBDIRECTORA,
        'anio_escolar_id' => $anio->id,
    ];

    // 1. Portada de Subdirectora con buscador de ambos estudiantes
    $this->actingAs($subdirectora)
        ->withSession($sesionSub)
        ->get(route('talleres.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionTalleres/Index')
            ->has('buscadorEstudiantes', 2)
            ->where('metricas.pendientes_asignacion', 1)
        );

    // 2. Subpágina de Talleres y Pagos
    $this->actingAs($subdirectora)
        ->withSession($sesionSub)
        ->get(route('talleres.listado'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionTalleres/Listado/Index')
            ->where('metricas.estudiantes_inscritos', 1)
        );

    // 3. Al seleccionar perfil de alumno, abre directamente solo su perfil individual
    $this->actingAs($subdirectora)
        ->withSession($sesionSub)
        ->get(route('talleres.estudiantes.historial', $estConTaller->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionTalleres/Estudiantes/Historial')
            ->where('ficha.estudiante.id', $estConTaller->id)
            ->has('ficha.periodos', 1)
        );

    $this->actingAs($subdirectora)
        ->withSession($sesionSub)
        ->get(route('talleres.estudiantes.historial', $estSinTaller->id))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionTalleres/Estudiantes/Historial')
            ->where('ficha.estudiante.id', $estSinTaller->id)
            ->has('ficha.periodos', 0)
        );

    // 4. Jefe de Taller ve solo su taller asignado en listado y buscador vacío en portada
    $sesionJefe = [
        'rol_activo' => Permisos::ROL_JEFE_TALLER,
        'anio_escolar_id' => $anio->id,
    ];

    $this->actingAs($jefe)
        ->withSession($sesionJefe)
        ->get(route('talleres.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionTalleres/Index')
            ->has('buscadorEstudiantes', 0)
            ->where('metricas.talleres_visibles', 1)
        );

    $this->actingAs($jefe)
        ->withSession($sesionJefe)
        ->get(route('talleres.listado'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionTalleres/Listado/Index')
            ->has('talleres', 1)
            ->where('talleres.0.id', $tallerCarp->id)
        );

    expect($tallerElec->id)->not->toBe($tallerCarp->id);
});

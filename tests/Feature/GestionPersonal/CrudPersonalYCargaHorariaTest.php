<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Models\PersonalAreaCurso;
use App\Modules\Shared\Exceptions\BorradoFisicoProhibido;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::where('usuario', 'admin')->firstOrFail();
});

it('lista el directorio con filtros de busqueda, estado y condicion laboral', function () {
    Personal::create([
        'nombres' => 'Rosa María',
        'apellido_paterno' => 'Cáceres',
        'apellido_materno' => 'Linares',
        'dni' => '40112233',
        'cargo' => 'Docente',
        'especialidad' => 'Matemática',
        'condicion_laboral' => 'nombrado',
        'activo' => true,
    ]);

    Personal::create([
        'nombres' => 'Pedro',
        'apellido_paterno' => 'Huamán',
        'dni' => null,
        'cargo' => 'Auxiliar',
        'condicion_laboral' => 'contratado',
        'activo' => false,
        'fecha_cese' => '2025-12-30',
    ]);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->get(route('personal.index', ['buscar' => 'Cáceres', 'estado' => 'activos', 'condicion' => 'nombrado']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('GestionPersonal/Index')
            ->has('personal.data', 1)
            ->where('personal.data.0.dni', '40112233')
            ->where('metricas.inactivos', 1)
        );
});

it('crea personal con DNI de 8 digitos o sin DNI opcional y calcula automaticamente total_horas', function () {
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.store'), [
            'dni' => '45896321',
            'apellido_paterno' => 'Mendoza',
            'apellido_materno' => 'Salas',
            'nombres' => 'Héctor Raúl',
            'celular' => '959001122',
            'cargo' => 'Docente',
            'especialidad' => 'Mecánica Automotriz',
            'condicion_laboral' => 'nombrado',
            'fecha_ingreso' => '2020-03-01',
            'aulas_a_cargo' => '',
            'areas_cursos' => [
                ['nombre' => 'Educación para el Trabajo', 'horas' => 24],
                ['nombre' => 'Tutoría y Orientación', 'horas' => 2],
            ],
        ])
        ->assertRedirect(route('personal.index'));

    $docente = Personal::where('dni', '45896321')->firstOrFail();
    expect($docente->total_horas)->toBe(26)
        ->and($docente->activo)->toBeTrue()
        ->and($docente->areasCursosActivos)->toHaveCount(2);

    // Registro sin DNI (pendiente de regularizar)
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->post(route('personal.store'), [
            'dni' => '',
            'apellido_paterno' => 'Zúñiga',
            'apellido_materno' => '',
            'nombres' => 'Patricia',
            'cargo' => 'Auxiliar de Educación',
            'condicion_laboral' => 'contratado',
            'aulas_a_cargo' => '1ro A, 1ro B',
            'areas_cursos' => [],
        ])
        ->assertRedirect(route('personal.index'));

    $auxiliar = Personal::where('apellido_paterno', 'Zúñiga')->firstOrFail();
    expect($auxiliar->dni)->toBeNull()
        ->and($auxiliar->total_horas)->toBe(0)
        ->and($auxiliar->aulas_a_cargo)->toBe('1ro A, 1ro B');
});

it('rechaza DNI invalido o duplicado al registrar personal', function () {
    Personal::create([
        'nombres' => 'Luis',
        'apellido_paterno' => 'Tapia',
        'dni' => '41112222',
    ]);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->from(route('personal.create'))
        ->post(route('personal.store'), [
            'dni' => '1234567', // 7 digitos
            'apellido_paterno' => 'Vega',
            'nombres' => 'Marco',
        ])
        ->assertRedirect(route('personal.create'))
        ->assertSessionHasErrors('dni');

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->from(route('personal.create'))
        ->post(route('personal.store'), [
            'dni' => '41112222', // duplicado
            'apellido_paterno' => 'Vega',
            'nombres' => 'Marco',
        ])
        ->assertRedirect(route('personal.create'))
        ->assertSessionHasErrors('dni');
});

it('edita personal y sincroniza areas_cursos desactivando sin borrado fisico y recalculando total_horas', function () {
    $persona = Personal::create([
        'nombres' => 'Carmen',
        'apellido_paterno' => 'Delgado',
        'dni' => '43334444',
        'cargo' => 'Docente',
        'condicion_laboral' => 'contratado',
    ]);

    $cursoMat = PersonalAreaCurso::create([
        'personal_id' => $persona->id,
        'nombre' => 'Matemática',
        'horas' => 16,
        'activo' => true,
    ]);
    $cursoFis = PersonalAreaCurso::create([
        'personal_id' => $persona->id,
        'nombre' => 'Física',
        'horas' => 8,
        'activo' => true,
    ]);
    $persona->update(['total_horas' => 24]);

    // Edita datos, cambia horas de Matematica, retira Fisica y agrega Tutoria
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->put(route('personal.update', $persona->id), [
            'dni' => '43334444',
            'apellido_paterno' => 'Delgado',
            'apellido_materno' => 'Pinto',
            'nombres' => 'Carmen Rosa',
            'cargo' => 'Docente',
            'condicion_laboral' => 'nombrado',
            'areas_cursos' => [
                ['id' => $cursoMat->id, 'nombre' => 'Matemática', 'horas' => 18],
                ['id' => null, 'nombre' => 'Tutoría', 'horas' => 2],
            ],
        ])
        ->assertRedirect(route('personal.index'));

    $persona->refresh();
    $cursoFis->refresh();

    expect($persona->condicion_laboral)->toBe('nombrado')
        ->and($persona->total_horas)->toBe(20)
        ->and($cursoFis->activo)->toBeFalse() // Cero borrado fisico: sigue existiendo como inactivo
        ->and(PersonalAreaCurso::where('personal_id', $persona->id)->count())->toBe(3)
        ->and($persona->areasCursosActivos()->count())->toBe(2);

    // Tambien mediante el endpoint directo de carga horaria
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA])
        ->put(route('personal.areas-cursos.sincronizar', $persona->id), [
            'areas_cursos' => [
                ['id' => $cursoMat->id, 'nombre' => 'Matemática Avanzada', 'horas' => 22],
            ],
        ])
        ->assertRedirect();

    expect($persona->fresh()->total_horas)->toBe(22);
});

it('permite editar Personal aunque el anio escolar seleccionado en sesion este cerrado por ser modulo continuo', function () {
    $anioCerrado = AnioEscolar::create([
        'anio' => 2024,
        'estado' => 'cerrado',
        'fecha_apertura' => '2024-03-01',
        'fecha_cierre' => '2024-12-20',
    ]);

    $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_OFICINISTA,
            'anio_escolar_id' => $anioCerrado->id,
        ])
        ->post(route('personal.store'), [
            'apellido_paterno' => 'Carpio',
            'nombres' => 'Alberto',
            'cargo' => 'Administrativo',
            'areas_cursos' => [['nombre' => 'Secretaría', 'horas' => 40]],
        ])
        ->assertRedirect(route('personal.index'));

    expect(Personal::where('apellido_paterno', 'Carpio')->where('total_horas', 40)->exists())->toBeTrue();
});

it('bloquea borrado fisico en modelo PersonalAreaCurso', function () {
    $persona = Personal::create(['nombres' => 'Ana', 'apellido_paterno' => 'Lozano']);
    $area = PersonalAreaCurso::create([
        'personal_id' => $persona->id,
        'nombre' => 'Comunicación',
        'horas' => 12,
    ]);

    expect(fn () => $area->delete())->toThrow(BorradoFisicoProhibido::class);
});

it('bloquea DELETE directo por trigger en tabla personal_areas_cursos', function () {
    $persona = Personal::create(['nombres' => 'Ana', 'apellido_paterno' => 'Lozano']);
    $area = PersonalAreaCurso::create([
        'personal_id' => $persona->id,
        'nombre' => 'Comunicación',
        'horas' => 12,
    ]);

    expect(fn () => DB::table('personal_areas_cursos')->where('id', $area->id)->delete())
        ->toThrow(QueryException::class);
});

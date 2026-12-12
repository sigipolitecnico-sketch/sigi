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
use App\Modules\Shared\Exceptions\BorradoFisicoProhibido;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();

    $this->seccion1A = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
});

it('registra estudiantes y apoderados con DNI peruano, documentos extranjeros y sin documento sin autogenerar jamas codigo_siagie', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    // 1. Estudiante peruano con DNI de 8 digitos y SIN codigo_siagie (jamas debe autogenerarse)
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'fecha_matricula' => '2026-03-05',
            'apellido_paterno' => 'Condori',
            'apellido_materno' => 'Quispe',
            'nombres' => 'Luis Alberto',
            'tipo_documento' => 'dni',
            'numero_documento' => '75412369',
            'codigo_siagie' => '',
            'direccion' => 'Av. Independencia 420',
            'apoderado_apellidos' => 'Condori Mamani',
            'apoderado_nombres' => 'Mario',
            'apoderado_tipo_documento' => 'dni',
            'apoderado_numero_documento' => '41258741',
            'apoderado_telefono' => '959112233',
        ])
        ->assertRedirect(route('oficina.index'));

    $peruano = Estudiante::query()->where('numero_documento', '75412369')->firstOrFail();
    expect($peruano->tipo_documento)->toBe('dni')
        ->and($peruano->codigo_siagie)->toBeNull()
        ->and($peruano->apoderado)->not->toBeNull()
        ->and($peruano->apoderado->numero_documento)->toBe('41258741');

    // 2. Estudiante extranjero con CE alfanumerico y codigo SIAGIE oficial de 14 digitos
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'traslado',
            'fecha_matricula' => '2026-03-06',
            'apellido_paterno' => 'Rodríguez',
            'apellido_materno' => 'Pérez',
            'nombres' => 'Valentina',
            'tipo_documento' => 'ce',
            'numero_documento' => 'ce00987654',
            'codigo_siagie' => '20260012345678',
            'apoderado_apellidos' => 'Pérez Gómez',
            'apoderado_nombres' => 'Carolina',
            'apoderado_tipo_documento' => 'pasaporte',
            'apoderado_numero_documento' => 'ab1234567',
            'apoderado_telefono' => '958445566',
        ])
        ->assertRedirect(route('oficina.index'));

    $extranjera = Estudiante::query()->where('codigo_siagie', '20260012345678')->firstOrFail();
    expect($extranjera->tipo_documento)->toBe('ce')
        ->and($extranjera->numero_documento)->toBe('CE00987654')
        ->and($extranjera->apoderado->tipo_documento)->toBe('pasaporte')
        ->and($extranjera->apoderado->numero_documento)->toBe('AB1234567');

    // 3. Dos estudiantes distintos con documento pendiente (vacio) — ambos permitidos con ID interno unico
    foreach (['Mateo', 'Sebastián'] as $nombreSinDoc) {
        $this->actingAs($this->usuario)
            ->withSession($sesion)
            ->post(route('oficina.matriculas.store'), [
                'anio_escolar_id' => $this->anioActivo->id,
                'seccion_id' => $this->seccion1A->id,
                'tipo' => 'nuevo',
                'apellido_paterno' => 'Huamán',
                'apellido_materno' => '',
                'nombres' => $nombreSinDoc,
                'tipo_documento' => '',
                'numero_documento' => '',
                'codigo_siagie' => '',
            ])
            ->assertRedirect(route('oficina.index'));
    }

    expect(Estudiante::query()->whereNull('numero_documento')->count())->toBe(2);
});

it('rechaza formatos invalidos o incompletos de documento y codigo_siagie asi como duplicados', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    Estudiante::create([
        'apellido_paterno' => 'Flores',
        'nombres' => 'Ana',
        'tipo_documento' => 'dni',
        'numero_documento' => '71234567',
        'codigo_siagie' => '12345678901234',
        'estado' => 'activo',
    ]);

    // DNI de 7 digitos
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'apellido_paterno' => 'Cáceres',
            'nombres' => 'Pedro',
            'tipo_documento' => 'dni',
            'numero_documento' => '7123456',
        ])
        ->assertSessionHasErrors('numero_documento');

    // CE demasiado corto (< 4 caracteres)
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'apellido_paterno' => 'Cáceres',
            'nombres' => 'Pedro',
            'tipo_documento' => 'ce',
            'numero_documento' => 'A12',
        ])
        ->assertSessionHasErrors('numero_documento');

    // Numero sin tipo_documento
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'apellido_paterno' => 'Cáceres',
            'nombres' => 'Pedro',
            'tipo_documento' => '',
            'numero_documento' => '76543210',
        ])
        ->assertSessionHasErrors('tipo_documento');

    // Codigo SIAGIE de 10 digitos (debe ser exactamente 14)
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'apellido_paterno' => 'Cáceres',
            'nombres' => 'Pedro',
            'codigo_siagie' => '1234567890',
        ])
        ->assertSessionHasErrors('codigo_siagie');

    // Documento duplicado y SIAGIE duplicado
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'apellido_paterno' => 'Otro',
            'nombres' => 'Alumno',
            'tipo_documento' => 'dni',
            'numero_documento' => '71234567',
        ])
        ->assertSessionHasErrors('numero_documento');

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.matriculas.create'))
        ->post(route('oficina.matriculas.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'seccion_id' => $this->seccion1A->id,
            'tipo' => 'nuevo',
            'apellido_paterno' => 'Otro',
            'nombres' => 'Alumno',
            'codigo_siagie' => '12345678901234',
        ])
        ->assertSessionHasErrors('codigo_siagie');
});

it('edita la ficha unica del estudiante reutilizando o actualizando su apoderado y consulta padron', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $apoderado = Apoderado::create([
        'apellidos' => 'Vargas Llosa',
        'nombres' => 'Jorge',
        'tipo_documento' => 'dni',
        'numero_documento' => '29445566',
        'telefono' => '959000111',
        'activo' => true,
    ]);

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Vargas',
        'nombres' => 'Lucía',
        'estado' => 'activo',
    ]);

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.apoderados.buscar', ['q' => '29445']))
        ->assertOk()
        ->assertJsonPath('apoderados.0.id', $apoderado->id);

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->put(route('oficina.estudiantes.update', $estudiante->id), [
            'apellido_paterno' => 'Vargas',
            'apellido_materno' => 'Salas',
            'nombres' => 'Lucía Fernanda',
            'tipo_documento' => 'dni',
            'numero_documento' => '74889900',
            'codigo_siagie' => '20240099887766',
            'direccion' => 'Calle Melgar 301',
            'apoderado_id' => $apoderado->id,
            'apoderado_apellidos' => 'Vargas Llosa',
            'apoderado_nombres' => 'Jorge',
            'apoderado_tipo_documento' => 'dni',
            'apoderado_numero_documento' => '29445566',
            'apoderado_telefono' => '959888999',
        ])
        ->assertRedirect();

    $estudiante->refresh();
    $apoderado->refresh();

    expect($estudiante->numero_documento)->toBe('74889900')
        ->and($estudiante->codigo_siagie)->toBe('20240099887766')
        ->and($estudiante->apoderado_id)->toBe($apoderado->id)
        ->and($apoderado->telefono)->toBe('959888999');

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.index', ['buscar' => '74889900']))
        ->assertOk();

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->get(route('oficina.estudiantes.edit', $estudiante->id))
        ->assertOk();
});

it('impide borrado fisico en modelos Eloquent de OficinaMatricula', function () {
    $apoderado = Apoderado::create(['apellidos' => 'Paz', 'nombres' => 'Rosa']);
    $estudiante = Estudiante::create(['apellido_paterno' => 'Paz', 'nombres' => 'Leo', 'apoderado_id' => $apoderado->id]);
    $matricula = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->seccion1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $derivacion = DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 1,
        'fecha_ingreso' => '2026-03-10',
        'documento' => 'FUT 001',
        'interesado_texto' => 'Externo',
        'tipo_documento' => 'FUT',
        'asunto' => 'Constancia',
    ]);

    expect(fn () => $apoderado->delete())->toThrow(BorradoFisicoProhibido::class)
        ->and(fn () => $estudiante->delete())->toThrow(BorradoFisicoProhibido::class)
        ->and(fn () => $matricula->delete())->toThrow(BorradoFisicoProhibido::class)
        ->and(fn () => $derivacion->delete())->toThrow(BorradoFisicoProhibido::class);
});

it('impide DELETE directo por trigger PostgreSQL en tablas de OficinaMatricula', function () {
    $estudiante = Estudiante::create(['apellido_paterno' => 'Ticona', 'nombres' => 'Raúl']);

    expect(fn () => DB::table('estudiantes')->where('id', $estudiante->id)->delete())
        ->toThrow(QueryException::class);
});

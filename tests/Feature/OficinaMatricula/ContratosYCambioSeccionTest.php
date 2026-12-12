<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\OficinaMatricula\Contracts\CambioSeccionService;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Services\CambioSeccionMatriculaService;
use App\Modules\OficinaMatricula\Services\EstudiantesConsultaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $this->anioCerrado = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-20',
    ]);

    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();
    $grado3 = Grado::query()->where('numero', 3)->firstOrFail();

    $this->sec2A = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'A', 'activo' => true]);
    $this->sec2B = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'B', 'activo' => true]);
    $this->sec2CInactiva = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado2->id, 'letra' => 'C', 'activo' => false]);
    $this->sec3A = Seccion::create(['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $grado3->id, 'letra' => 'A', 'activo' => true]);
    $this->sec2ACerrado = Seccion::create(['anio_escolar_id' => $this->anioCerrado->id, 'grado_id' => $grado2->id, 'letra' => 'A', 'activo' => true]);
    $this->sec2BCerrado = Seccion::create(['anio_escolar_id' => $this->anioCerrado->id, 'grado_id' => $grado2->id, 'letra' => 'B', 'activo' => true]);
});

it('resuelve EstudiantesLookupService exponiendo fichas, matricula vigente y contacto de apoderado para Talleres', function () {
    $lookup = app(EstudiantesLookupService::class);
    expect($lookup)->toBeInstanceOf(EstudiantesConsultaService::class);

    $apoderado = Apoderado::create([
        'apellidos' => 'Paredes Luna',
        'nombres' => 'Silvia',
        'tipo_documento' => 'dni',
        'numero_documento' => '44556677',
        'telefono' => '959444333',
        'activo' => true,
    ]);

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Gómez',
        'apellido_materno' => 'Paredes',
        'nombres' => 'Renato',
        'tipo_documento' => 'dni',
        'numero_documento' => '75123456',
        'codigo_siagie' => '20260011223344',
        'apoderado_id' => $apoderado->id,
    ]);

    $matricula = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);

    $mapa = $lookup->estudiantes([$estudiante->id]);
    expect($mapa)->toHaveKey($estudiante->id)
        ->and($mapa[$estudiante->id]['nombre_completo'])->toBe('Gómez Paredes, Renato')
        ->and($mapa[$estudiante->id]['codigo_siagie'])->toBe('20260011223344');

    $matInfo = $lookup->matriculaDe($estudiante->id, $this->anioActivo->id);
    expect($matInfo)->toBe([
        'matricula_id' => (int) $matricula->id,
        'grado' => '2do',
        'seccion' => 'A',
        'seccion_id' => (int) $this->sec2A->id,
    ]);

    $contacto = $lookup->contactoApoderado($estudiante->id);
    expect($contacto['apoderado'])->toBe('Paredes Luna, Silvia')
        ->and($contacto['telefono'])->toBe('959444333');

    $vigentes = $lookup->matriculasDelAnio($this->anioActivo->id);
    expect($vigentes)->toHaveCount(1)
        ->and($vigentes[0]['matricula_id'])->toBe((int) $matricula->id);
});

it('permite cambiar seccion con CambioSeccionService dentro del mismo grado registrando auditoria y rechaza cambiar de grado, seccion inactiva o anio cerrado', function () {
    $servicio = app(CambioSeccionService::class);
    expect($servicio)->toBeInstanceOf(CambioSeccionMatriculaService::class);

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Quispe',
        'nombres' => 'Fabián',
    ]);

    $matricula = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec2A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);

    // 1. Cambio valido: 2do A -> 2do B con motivo obligatorio
    $servicio->cambiarSeccion(
        matriculaId: $matricula->id,
        nuevaSeccionId: $this->sec2B->id,
        motivo: 'Cambio de taller técnico de Carpintería a Electricidad',
        usuarioId: $this->usuario->id,
    );

    $matricula->refresh();
    expect($matricula->seccion_id)->toBe($this->sec2B->id)
        ->and(
            DB::table('audit_log')
                ->where('accion', 'cambiar_seccion_matricula')
                ->where('tabla', 'matriculas')
                ->where('registro_id', (string) $matricula->id)
                ->where('motivo', 'Cambio de taller técnico de Carpintería a Electricidad')
                ->exists()
        )->toBeTrue();

    // 2. Rechaza cambio a otro grado (2do B -> 3ro A)
    expect(fn () => $servicio->cambiarSeccion(
        matriculaId: $matricula->id,
        nuevaSeccionId: $this->sec3A->id,
        motivo: 'Intento inválido de subir de grado',
        usuarioId: $this->usuario->id,
    ))->toThrow(ValidationException::class);

    expect($matricula->fresh()->seccion_id)->toBe($this->sec2B->id);

    // 3. Rechaza seccion inactiva del mismo grado (2do B -> 2do C inactiva)
    expect(fn () => $servicio->cambiarSeccion(
        matriculaId: $matricula->id,
        nuevaSeccionId: $this->sec2CInactiva->id,
        motivo: 'Sección desactivada',
        usuarioId: $this->usuario->id,
    ))->toThrow(ValidationException::class);

    // 4. Rechaza motivo vacio
    expect(fn () => $servicio->cambiarSeccion(
        matriculaId: $matricula->id,
        nuevaSeccionId: $this->sec2A->id,
        motivo: '   ',
        usuarioId: $this->usuario->id,
    ))->toThrow(ValidationException::class);

    // 5. Rechaza cambio de seccion en anio escolar cerrado
    $matriculaCerrada = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioCerrado->id,
        'seccion_id' => $this->sec2ACerrado->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);

    expect(fn () => $servicio->cambiarSeccion(
        matriculaId: $matriculaCerrada->id,
        nuevaSeccionId: $this->sec2BCerrado->id,
        motivo: 'Intento en año cerrado',
        usuarioId: $this->usuario->id,
    ))->toThrow(ValidationException::class);
});

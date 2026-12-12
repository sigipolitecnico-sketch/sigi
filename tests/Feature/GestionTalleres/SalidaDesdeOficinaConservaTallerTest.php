<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $this->grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->grado3 = Grado::query()->where('numero', 3)->firstOrFail();

    $this->sec1A = Seccion::firstOrCreate(
        ['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $this->grado1->id, 'letra' => 'A'],
        ['activo' => true],
    );
    $this->sec3A = Seccion::firstOrCreate(
        ['anio_escolar_id' => $this->anioActivo->id, 'grado_id' => $this->grado3->id, 'letra' => 'A'],
        ['activo' => true],
    );

    $this->tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();
});

it('cuando la Oficinista marca a un alumno como trasladado aparece en Trasladados y Retirados de Talleres conservando su taller', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Quispe',
        'nombres' => 'Rosa',
        'tipo_documento' => 'dni',
        'numero_documento' => '76990011',
        'estado' => 'activo',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec3A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'heredado',
    ]);

    // La Oficinista lo marca desde Matrículas (misma función que usa Talleres)
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $this->anioActivo->id])
        ->post(route('oficina.matriculas.estado', $mat->id), [
            'estado' => 'trasladado',
            'fecha_salida' => '2026-08-01',
            'motivo' => 'Traslado a otra I.E.',
        ])
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioActivo->id])
        ->get(route('talleres.trasladados-retirados.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('salidas', 1)
            ->where('salidas.0.matricula_id', $mat->id)
            ->where('salidas.0.estado_matricula', 'trasladado')
            ->where('salidas.0.taller_id', $this->tallerElec->id)
        );
});

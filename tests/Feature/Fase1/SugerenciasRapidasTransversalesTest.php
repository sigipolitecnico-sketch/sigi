<?php

use App\Modules\Administracion\Database\Seeders\GradosSeeder;
use App\Modules\Administracion\Database\Seeders\RolesPermisosSeeder;
use App\Modules\Administracion\Database\Seeders\TalleresSeeder;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed([
        GradosSeeder::class,
        TalleresSeeder::class,
        RolesPermisosSeeder::class,
    ]);
});

it('devuelve sugerencias rapidas en vivo en cada modulo respetando estrictamente los permisos del rol_activo', function () {
    $ficha = Personal::create([
        'nombres' => 'Lucia',
        'apellido_paterno' => 'Paredes',
        'apellido_materno' => 'Quispe',
        'dni' => '45879632',
        'cargo' => 'Administrativa',
        'activo' => true,
    ]);

    $usuario = Usuario::create([
        'personal_id' => $ficha->id,
        'usuario' => '45879632',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $usuario->syncRoles([
        Permisos::ROL_ADMIN,
        Permisos::ROL_OFICINISTA,
    ]);

    $anio = AnioEscolar::create([
        'anio' => 2026,
        'estado' => 'activo',
        'fecha_apertura' => '2026-03-01',
    ]);

    $gradoId = (int) Grado::query()->where('numero', 1)->value('id');
    $seccion = Seccion::create([
        'anio_escolar_id' => $anio->id,
        'grado_id' => $gradoId,
        'letra' => 'A',
        'activo' => true,
    ]);

    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Condori',
        'apellido_materno' => 'Mamani',
        'nombres' => 'Mateo',
        'tipo_documento' => 'dni',
        'numero_documento' => '75123698',
        'estado' => 'activo',
    ]);

    Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $anio->id,
        'seccion_id' => $seccion->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2026-03-05',
    ]);

    DerivacionDocumento::create([
        'anio_escolar_id' => $anio->id,
        'numero' => 1,
        'fecha_ingreso' => '2026-03-10',
        'documento' => 'FUT-001',
        'interesado_texto' => 'UGEL Arequipa Norte',
        'tipo_documento' => 'FUT',
        'asunto' => 'Certificado de estudios',
    ]);

    // 1. Personal es de la Oficinista; Usuarios del Administrador
    $this->actingAs($usuario)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $anio->id])
        ->getJson(route('personal.sugerencias', ['q' => 'Paredes']))
        ->assertForbidden();

    $this->actingAs($usuario)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $anio->id])
        ->getJson(route('personal.sugerencias', ['q' => 'Paredes']))
        ->assertOk()
        ->assertJsonPath('sugerencias.0.dni', '45879632');

    $this->actingAs($usuario)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $anio->id])
        ->getJson(route('administracion.usuarios.sugerencias', ['q' => '4587']))
        ->assertOk()
        ->assertJsonPath('sugerencias.0.usuario', '45879632');

    // 2. Como Oficinista: Matriculas, Estudiantes y Derivaciones OK
    $this->actingAs($usuario)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $anio->id])
        ->getJson(route('oficina.matriculas.sugerencias', ['q' => 'Condori']))
        ->assertOk()
        ->assertJsonPath('sugerencias.0.estudiante.numero_documento', '75123698');

    $this->actingAs($usuario)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $anio->id])
        ->getJson(route('oficina.estudiantes.sugerencias', ['q' => '7512']))
        ->assertOk()
        ->assertJsonPath('sugerencias.0.nombre_completo', 'Condori Mamani, Mateo');

    $this->actingAs($usuario)
        ->withSession(['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $anio->id])
        ->getJson(route('oficina.derivaciones.sugerencias', ['q' => 'UGEL']))
        ->assertOk()
        ->assertJsonPath('sugerencias.0.documento', 'FUT-001');
});

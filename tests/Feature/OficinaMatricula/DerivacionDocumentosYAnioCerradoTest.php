<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();

    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $this->anioCerrado = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-22',
    ]);

    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->secActivo = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->secCerrado = Seccion::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
});

it('registra derivaciones con correlativo anual y exactamente un interesado entre personal, apoderado o texto libre, permitiendo editar y anular con motivo', function () {
    $sesion = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $docente = Personal::create([
        'nombres' => 'Héctor',
        'apellido_paterno' => 'Linares',
        'dni' => '29887766',
        'cargo' => 'Docente',
        'activo' => true,
    ]);

    $apoderado = Apoderado::create([
        'apellidos' => 'Aguilar Ramos',
        'nombres' => 'Teresa',
        'tipo_documento' => 'dni',
        'numero_documento' => '43556677',
        'telefono' => '959223344',
    ]);

    // Buscador de Personal via contrato PersonalLookupService
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->getJson(route('oficina.derivaciones.personal', ['q' => 'Linares']))
        ->assertOk()
        ->assertJsonPath('personal.0.id', $docente->id);

    // 1. Interesado: Personal de la I.E. -> correlativo 1
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.derivaciones.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'fecha_ingreso' => '2026-03-10',
            'documento' => 'Informe N.º 004-2026',
            'interesado_modo' => 'personal',
            'interesado_personal_id' => $docente->id,
            'tipo_documento' => 'Informe',
            'asunto' => 'Requerimiento de materiales pedagógicos',
            'destino' => 'Dirección',
            'fecha_derivacion' => '2026-03-11',
        ])
        ->assertRedirect(route('oficina.derivaciones.index'));

    // 2. Interesado: Apoderado -> correlativo 2
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.derivaciones.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'fecha_ingreso' => '2026-03-12',
            'documento' => 'FUT 0891',
            'interesado_modo' => 'apoderado',
            'interesado_apoderado_id' => $apoderado->id,
            'tipo_documento' => 'FUT',
            'asunto' => 'Solicitud de certificado de estudios',
        ])
        ->assertRedirect(route('oficina.derivaciones.index'));

    // 3. Interesado: Texto libre -> correlativo 3
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.derivaciones.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'fecha_ingreso' => '2026-03-13',
            'documento' => 'Oficio Múltiple 025-UGEL-AN',
            'interesado_modo' => 'texto',
            'interesado_texto' => 'UGEL Arequipa Norte',
            'tipo_documento' => 'Oficio',
            'asunto' => 'Cronograma de monitoreo escolar',
        ])
        ->assertRedirect(route('oficina.derivaciones.index'));

    $registros = DerivacionDocumento::query()
        ->where('anio_escolar_id', $this->anioActivo->id)
        ->orderBy('numero')
        ->get();

    expect($registros)->toHaveCount(3)
        ->and($registros->pluck('numero')->all())->toBe([1, 2, 3])
        ->and($registros[0]->interesado_personal_id)->toBe($docente->id)
        ->and($registros[0]->interesado_apoderado_id)->toBeNull()
        ->and($registros[0]->interesado_texto)->toBeNull()
        ->and($registros[1]->interesado_apoderado_id)->toBe($apoderado->id)
        ->and($registros[2]->interesado_texto)->toBe('UGEL Arequipa Norte');

    // Rechaza si no se indica interesado
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->from(route('oficina.derivaciones.index'))
        ->post(route('oficina.derivaciones.store'), [
            'anio_escolar_id' => $this->anioActivo->id,
            'fecha_ingreso' => '2026-03-14',
            'documento' => 'FUT s/n',
            'interesado_modo' => 'texto',
            'interesado_texto' => '',
            'tipo_documento' => 'FUT',
            'asunto' => 'Sin remitente',
        ])
        ->assertSessionHasErrors('interesado_texto');

    // Edita destino/derivacion del correlativo 2 y anula el correlativo 3 con motivo obligatorio
    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->put(route('oficina.derivaciones.update', $registros[1]->id), [
            'fecha_ingreso' => '2026-03-12',
            'documento' => 'FUT 0891',
            'interesado_modo' => 'apoderado',
            'interesado_apoderado_id' => $apoderado->id,
            'tipo_documento' => 'FUT',
            'asunto' => 'Solicitud de certificado de estudios',
            'destino' => 'Secretaría Académica',
            'fecha_derivacion' => '2026-03-14',
        ])
        ->assertRedirect();

    expect($registros[1]->fresh()->destino)->toBe('Secretaría Académica');

    $this->actingAs($this->usuario)
        ->withSession($sesion)
        ->post(route('oficina.derivaciones.anular', $registros[2]->id), [
            'motivo' => 'Registro duplicado por mesa de partes',
        ])
        ->assertRedirect();

    $anulada = $registros[2]->fresh();
    expect($anulada->estaAnulada())->toBeTrue()
        ->and($anulada->numero)->toBe(3)
        ->and(
            DB::table('audit_log')
                ->where('accion', 'anular_derivacion_documento')
                ->where('tabla', 'derivacion_documentos')
                ->where('registro_id', (string) $anulada->id)
                ->exists()
        )->toBeTrue();
});

it('garantiza a nivel PostgreSQL que derivacion_documentos tenga exactamente un interesado (num_nonnulls = 1)', function () {
    expect(fn () => DB::table('derivacion_documentos')->insert([
        'anio_escolar_id' => $this->anioActivo->id,
        'numero' => 99,
        'fecha_ingreso' => '2026-03-15',
        'documento' => 'FUT Inválido',
        'interesado_personal_id' => null,
        'interesado_apoderado_id' => null,
        'interesado_texto' => null,
        'tipo_documento' => 'FUT',
        'asunto' => 'Cero interesados',
        'created_at' => now(),
        'updated_at' => now(),
    ]))->toThrow(QueryException::class);
});

it('permite consultas y exportaciones en anio cerrado pero bloquea al 100 por ciento las escrituras de OficinaMatricula', function () {
    $estudiante = Estudiante::create([
        'apellido_paterno' => 'Delgado',
        'nombres' => 'Sofía',
        'tipo_documento' => 'dni',
        'numero_documento' => '76889900',
        'estado' => 'activo',
    ]);

    $matriculaCerrada = Matricula::create([
        'estudiante_id' => $estudiante->id,
        'anio_escolar_id' => $this->anioCerrado->id,
        'seccion_id' => $this->secCerrado->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
        'fecha_matricula' => '2025-03-03',
    ]);

    $derivacionCerrada = DerivacionDocumento::create([
        'anio_escolar_id' => $this->anioCerrado->id,
        'numero' => 1,
        'fecha_ingreso' => '2025-04-10',
        'documento' => 'FUT 2025-01',
        'interesado_texto' => 'Ciudadano Externo',
        'tipo_documento' => 'FUT',
        'asunto' => 'Constancia 2025',
    ]);

    $sesionCerrada = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioCerrado->id,
    ];

    // Consultas y descargas de nominas en anio cerrado: PERMITIDAS (modo solo lectura)
    $this->actingAs($this->usuario)->withSession($sesionCerrada)->get(route('oficina.index'))->assertOk();
    $this->actingAs($this->usuario)->withSession($sesionCerrada)->get(route('oficina.matriculas.create'))->assertOk();
    $this->actingAs($this->usuario)->withSession($sesionCerrada)->get(route('oficina.estudiantes.index'))->assertOk();
    $this->actingAs($this->usuario)->withSession($sesionCerrada)->get(route('oficina.derivaciones.index'))->assertOk();
    $this->actingAs($this->usuario)->withSession($sesionCerrada)->get(route('oficina.nominas.exportar.pdf'))->assertOk();

    // Todas las escrituras en sesion de anio cerrado: BLOQUEADAS (403)
    $this->actingAs($this->usuario)->withSession($sesionCerrada)
        ->post(route('oficina.matriculas.store'), ['anio_escolar_id' => $this->anioCerrado->id])
        ->assertForbidden();

    $this->actingAs($this->usuario)->withSession($sesionCerrada)
        ->put(route('oficina.estudiantes.update', $estudiante->id), ['apellido_paterno' => 'Delgado', 'nombres' => 'Sofía'])
        ->assertForbidden();

    $this->actingAs($this->usuario)->withSession($sesionCerrada)
        ->post(route('oficina.derivaciones.store'), ['anio_escolar_id' => $this->anioCerrado->id])
        ->assertForbidden();

    // Incluso si la sesion apunta al anio ACTIVO, mutar registros pertenecientes al anio CERRADO es rechazado por Policy (403)
    $sesionActiva = [
        'rol_activo' => Permisos::ROL_OFICINISTA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    $this->actingAs($this->usuario)->withSession($sesionActiva)
        ->put(route('oficina.matriculas.update', $matriculaCerrada->id), [
            'seccion_id' => $this->secCerrado->id,
            'tipo' => 'nuevo',
            'fecha_matricula' => '2025-03-05',
        ])
        ->assertForbidden();

    $this->actingAs($this->usuario)->withSession($sesionActiva)
        ->post(route('oficina.matriculas.estado', $matriculaCerrada->id), [
            'estado' => 'retirado',
            'fecha_salida' => '2025-08-01',
            'motivo' => 'Intento extemporáneo',
        ])
        ->assertForbidden();

    $this->actingAs($this->usuario)->withSession($sesionActiva)
        ->put(route('oficina.derivaciones.update', $derivacionCerrada->id), [
            'fecha_ingreso' => '2025-04-10',
            'documento' => 'FUT Editado',
            'interesado_modo' => 'texto',
            'interesado_texto' => 'Externo',
            'tipo_documento' => 'FUT',
            'asunto' => 'Cambio prohibido',
        ])
        ->assertForbidden();

    $this->actingAs($this->usuario)->withSession($sesionActiva)
        ->post(route('oficina.derivaciones.anular', $derivacionCerrada->id), [
            'motivo' => 'Anulación prohibida en año cerrado',
        ])
        ->assertForbidden();
});

it('el personal inactivo no aparece ni puede elegirse como interesado en derivaciones nuevas, pero sigue en las antiguas', function () {
    $sesion = ['rol_activo' => Permisos::ROL_OFICINISTA, 'anio_escolar_id' => $this->anioActivo->id];
    $cesado = Personal::create(['nombres' => 'Hugo', 'apellido_paterno' => 'Cesado', 'dni' => '40001111', 'activo' => true]);

    $base = [
        'anio_escolar_id' => $this->anioActivo->id,
        'fecha_ingreso' => '2026-04-10',
        'documento' => 'Oficio 1',
        'interesado_modo' => 'personal',
        'interesado_personal_id' => $cesado->id,
        'tipo_documento' => 'Oficio',
        'asunto' => 'Pedido',
    ];
    $this->actingAs($this->usuario)->withSession($sesion)
        ->post(route('oficina.derivaciones.store'), $base)->assertRedirect();
    $antigua = DerivacionDocumento::query()->latest('id')->firstOrFail();

    // La Oficinista lo inactiva en Gestion de Personal
    $this->actingAs($this->usuario)->withSession($sesion)
        ->post(route('personal.inactivar', $cesado->id), ['fecha_cese' => '2026-05-01'])->assertRedirect();

    // Ya no sale en la busqueda de interesados
    $this->actingAs($this->usuario)->withSession($sesion)
        ->getJson(route('oficina.derivaciones.personal', ['q' => 'Cesado']))
        ->assertOk()
        ->assertJsonCount(0, 'personal');

    // No se puede elegir en una derivacion nueva
    $this->actingAs($this->usuario)->withSession($sesion)
        ->post(route('oficina.derivaciones.store'), [...$base, 'documento' => 'Oficio 2'])
        ->assertSessionHasErrors('interesado_personal_id');

    // La derivacion antigua se puede seguir editando con el mismo interesado
    $this->actingAs($this->usuario)->withSession($sesion)
        ->put(route('oficina.derivaciones.update', $antigua->id), [...$base, 'asunto' => 'Pedido corregido'])
        ->assertSessionHasNoErrors();
    expect($antigua->fresh()->asunto)->toBe('Pedido corregido');
});

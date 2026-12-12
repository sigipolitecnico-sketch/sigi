<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anio2025 = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-20',
    ]);
    $this->anio2026 = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();

    $sec1A_2025 = Seccion::create(['anio_escolar_id' => $this->anio2025->id, 'grado_id' => $grado1->id, 'letra' => 'A', 'activo' => true]);
    $sec2A_2026 = Seccion::create(['anio_escolar_id' => $this->anio2026->id, 'grado_id' => $grado2->id, 'letra' => 'A', 'activo' => true]);

    $tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();

    $c2025 = ConceptoPago::create([
        'anio_escolar_id' => $this->anio2025->id,
        'taller_id' => $tallerCarp->id,
        'nombre' => 'Materiales 2025',
        'monto' => 35.00,
        'orden' => 1,
        'activo' => true,
    ]);
    $c2026 = ConceptoPago::create([
        'anio_escolar_id' => $this->anio2026->id,
        'taller_id' => $tallerCarp->id,
        'nombre' => 'Materiales 2026',
        'monto' => 45.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $this->apoderado = Apoderado::create([
        'apellidos' => 'Huanca Ríos',
        'nombres' => 'Rosa',
        'tipo_documento' => 'dni',
        'numero_documento' => '43221100',
        'telefono' => '958776655',
        'activo' => true,
    ]);

    $this->estudiante = Estudiante::create([
        'apellido_paterno' => 'Zeballos',
        'apellido_materno' => 'Huanca',
        'nombres' => 'Camila',
        'tipo_documento' => 'dni',
        'numero_documento' => '77441122',
        'apoderado_id' => $this->apoderado->id,
    ]);

    $mat2025 = Matricula::create([
        'estudiante_id' => $this->estudiante->id,
        'anio_escolar_id' => $this->anio2025->id,
        'seccion_id' => $sec1A_2025->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $ins2025 = InscripcionTaller::create([
        'matricula_id' => $mat2025->id,
        'estudiante_id' => $this->estudiante->id,
        'anio_escolar_id' => $this->anio2025->id,
        'taller_id' => $tallerCarp->id,
        'origen' => 'primera_asignacion',
    ]);
    PagoEstudiante::create([
        'inscripcion_id' => $ins2025->id,
        'concepto_pago_id' => $c2025->id,
        'monto' => 35.00,
        'estado' => 'pagado',
        'voucher_numero' => 'V-2025-11',
        'voucher_fecha' => '2025-05-10',
        'monto_pagado' => 35.00,
    ]);

    $mat2026 = Matricula::create([
        'estudiante_id' => $this->estudiante->id,
        'anio_escolar_id' => $this->anio2026->id,
        'seccion_id' => $sec2A_2026->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);
    $ins2026 = InscripcionTaller::create([
        'matricula_id' => $mat2026->id,
        'estudiante_id' => $this->estudiante->id,
        'anio_escolar_id' => $this->anio2026->id,
        'taller_id' => $tallerCarp->id,
        'origen' => 'heredado',
    ]);
    PagoEstudiante::create([
        'inscripcion_id' => $ins2026->id,
        'concepto_pago_id' => $c2026->id,
        'monto' => 45.00,
        'estado' => 'deuda',
    ]);
});

it('exporta la lista global de deudores en Excel y PDF, emite la Ficha Historica Individual en PDF y registra recordatorios por WhatsApp wa.me/51', function () {
    // 1. Vista de deudores
    $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->get(route('talleres.deudores.index'))
        ->assertOk();

    // 2. Exportacion Excel de deudores
    $respExcel = $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->get(route('talleres.deudores.exportar.excel', ['anio_escolar_id' => $this->anio2026->id]));

    $respExcel->assertOk();
    expect($respExcel->headers->get('content-disposition'))->toContain('deudores_talleres_');

    // 3. Exportacion PDF de deudores
    $respPdf = $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->get(route('talleres.deudores.exportar.pdf', ['anio_escolar_id' => $this->anio2026->id]));

    $respPdf->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // 4. Ficha individual historica de deudas (consolida 2025 y 2026)
    $respFicha = $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->get(route('talleres.estudiantes.ficha-deudas', $this->estudiante->id));

    $respFicha->assertOk()
        ->assertHeader('content-type', 'application/pdf');

    // 5. Recordatorio por WhatsApp: registra en comunicaciones_apoderado y genera wa.me/51958776655
    $respWa = $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->postJson(route('talleres.whatsapp.store'), [
            'anio_escolar_id' => $this->anio2026->id,
            'estudiante_id' => $this->estudiante->id,
            'telefono_destino' => '958 776 655',
            'asunto' => 'Recordatorio de cuota de Taller 2026',
            'mensaje' => 'Estimada Sra. Rosa, se recuerda la cuota pendiente de Materiales 2026 (S/ 45.00).',
        ]);

    $respWa->assertOk()
        ->assertJsonPath('total_envios_anio', 1);

    $urlWa = (string) $respWa->json('whatsapp_url');
    expect($urlWa)->toStartWith('https://wa.me/51958776655?text=');

    $comunicacion = ComunicacionApoderado::query()->firstOrFail();
    expect($comunicacion->estudiante_id)->toBe($this->estudiante->id)
        ->and($comunicacion->apoderado_id)->toBe($this->apoderado->id)
        ->and($comunicacion->telefono_destino)->toBe('51958776655')
        ->and($comunicacion->canal)->toBe('whatsapp');
});

it('permite adjuntar el historial multi-anual del estudiante al enviar recordatorio por WhatsApp', function () {
    // Vista previa del resumen historico para el modal
    $respResumen = $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->getJson(route('talleres.whatsapp.resumen-historial', $this->estudiante->id));

    $respResumen->assertOk();
    expect((string) $respResumen->json('texto'))
        ->toContain('HISTORIAL DE TALLERES Y PAGOS')
        ->toContain('Año 2026')
        ->toContain('Año 2025')
        ->and((string) $respResumen->json('ficha_pdf_url'))
        ->toContain('/talleres/estudiantes/'.$this->estudiante->id.'/ficha-deudas');

    // Envio con adjuntar_historial = true
    $respWa = $this->actingAs($this->admin)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->postJson(route('talleres.whatsapp.store'), [
            'anio_escolar_id' => $this->anio2026->id,
            'estudiante_id' => $this->estudiante->id,
            'telefono_destino' => '958776655',
            'asunto' => 'Estado histórico de talleres y pagos',
            'mensaje' => 'Estimada Sra. Rosa, remitimos el detalle consolidado de su menor hija.',
            'adjuntar_historial' => true,
        ]);

    $respWa->assertOk()
        ->assertJsonPath('adjuntar_historial', true);

    expect((string) $respWa->json('ficha_pdf_url'))
        ->toContain('/talleres/estudiantes/'.$this->estudiante->id.'/ficha-deudas');

    $comunicacion = ComunicacionApoderado::query()->latest('id')->firstOrFail();
    expect($comunicacion->mensaje)
        ->toContain('HISTORIAL DE TALLERES Y PAGOS')
        ->toContain('Total histórico pagado: S/ 35.00');
});

it('expone csrf_token vigente en las props compartidas de Inertia y acepta el registro de WhatsApp tras regenerar la sesion', function () {
    $this->admin->forceFill(['password' => 'ClavePrueba2026!'])->save();

    $tokenInvitado = csrf_token();

    // Iniciar sesion via flujo real (regenera ID de sesion) y cerrar sesion (regenera token CSRF)
    $this->post('/login', [
        'usuario' => 'admin',
        'password' => 'ClavePrueba2026!',
        '_token' => $tokenInvitado,
    ])->assertRedirect();

    $this->post('/logout', [
        '_token' => csrf_token(),
    ])->assertRedirect('/login');

    // Re-iniciar sesion como en navegacion SPA de Inertia sin recargar <head>
    $this->post('/login', [
        'usuario' => 'admin',
        'password' => 'ClavePrueba2026!',
        '_token' => csrf_token(),
    ])->assertRedirect();

    $tokenCompartido = '';

    $this->withSession([
        'rol_activo' => Permisos::ROL_SUBDIRECTORA,
        'anio_escolar_id' => $this->anio2026->id,
    ])->get(route('talleres.deudores.index'))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$tokenCompartido) {
            $props = $page->toArray()['props'];
            $tokenCompartido = (string) ($props['csrf_token'] ?? '');
            $page->where('csrf_token', csrf_token());
        });

    expect($tokenCompartido)->not->toBeEmpty()
        ->and($tokenCompartido)->toBe(csrf_token());

    $this->withMiddleware(ValidateCsrfToken::class)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->withHeaders([
            'X-CSRF-TOKEN' => $tokenCompartido,
            'X-Requested-With' => 'XMLHttpRequest',
        ])
        ->postJson(route('talleres.whatsapp.store'), [
            'anio_escolar_id' => $this->anio2026->id,
            'estudiante_id' => $this->estudiante->id,
            'telefono_destino' => '958776655',
            'asunto' => 'Recordatorio tras cambio de sesión SPA',
            'mensaje' => 'Recordatorio de cuota pendiente sin error 419.',
        ])
        ->assertOk()
        ->assertJsonPath('total_envios_anio', 1);
});

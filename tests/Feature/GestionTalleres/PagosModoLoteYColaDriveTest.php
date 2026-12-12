<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\AlmacenamientoEvidenciaDriveService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    $this->seed(DatabaseSeeder::class);

    $this->anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $this->sec1A = Seccion::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();

    $fichaJefe = Personal::create(['nombres' => 'Julio', 'apellido_paterno' => 'Paredes', 'dni' => '45123456']);
    $this->jefeCarp = Usuario::create([
        'personal_id' => $fichaJefe->id,
        'usuario' => 'jparedes',
        'password' => 'secreto123',
        'activo' => true,
    ]);
    $this->jefeCarp->assignRole(Permisos::ROL_JEFE_TALLER);

    AsignacionJefeTaller::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'usuario_id' => $this->jefeCarp->id,
        'fecha_inicio' => '2026-03-01',
        'fecha_fin' => null,
    ]);

    $this->concepto = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota Materiales',
        'monto' => 50.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $est = Estudiante::create([
        'apellido_paterno' => 'Chávez',
        'nombres' => 'Lucía',
        'tipo_documento' => 'dni',
        'numero_documento' => '74889900',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $this->inscripcion = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerCarp->id,
        'origen' => 'primera_asignacion',
    ]);
    $this->pago = PagoEstudiante::create([
        'inscripcion_id' => $this->inscripcion->id,
        'concepto_pago_id' => $this->concepto->id,
        'monto' => 50.00,
        'estado' => 'deuda',
    ]);
});

it('sube evidencia en cola a Google Drive API v3 (SIGI_Evidencias/Anio/Taller/Seccion), guarda evidencia_drive_id y elimina el temporal del VPS', function () {
    config([
        'services.google_drive.client_id' => 'fake-client-id',
        'services.google_drive.client_secret' => 'fake-client-secret',
        'services.google_drive.refresh_token' => 'fake-refresh-token',
        'services.google_drive.root_folder_id' => null,
        'services.google_drive.root_folder_name' => 'SIGI_Evidencias',
    ]);

    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response([
            'access_token' => 'ya29.fake_access_token',
            'expires_in' => 3600,
        ], 200),
        'https://www.googleapis.com/drive/v3/files*' => Http::sequence()
            // 1. Buscar carpeta SIGI_Evidencias (no existe -> se crea)
            ->push(['files' => []], 200)
            ->push(['id' => 'folder_root_123'], 200)
            // 2. Buscar carpeta del anio (existe)
            ->push(['files' => [['id' => 'folder_anio_2026', 'name' => (string) $this->anioActivo->anio]]], 200)
            // 3. Buscar carpeta CARP (no existe -> se crea)
            ->push(['files' => []], 200)
            ->push(['id' => 'folder_carp_456'], 200)
            // 4. Buscar carpeta de la sección "1ro A" (no existe -> se crea)
            ->push(['files' => []], 200)
            ->push(['id' => 'folder_1A_789'], 200)
            // 5. ¿Ya hay un archivo con el mismo nombre? (no)
            ->push(['files' => []], 200),
        'https://www.googleapis.com/upload/drive/v3/files*' => Http::response([
            'id' => 'drive_file_voucher_999',
            'name' => 'voucher.pdf',
        ], 200),
    ]);

    $pdfCortado = UploadedFile::fake()->create('lote_pag_1.pdf', 120, 'application/pdf');

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.registrar', $this->pago->id), [
            'voucher_numero' => '008811',
            'voucher_fecha' => '2026-04-15',
            'monto_pagado' => 50.00,
            'evidencia' => $pdfCortado,
        ])
        ->assertOk()
        ->assertJsonPath('pago.estado', 'pagado');

    $this->pago->refresh();

    expect($this->pago->evidencia_drive_id)->toBe('drive_file_voucher_999')
        ->and($this->pago->evidencia_estado)->toBe('sincronizado')
        ->and($this->pago->evidencia_temp_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('evidencias_temp'))->toBeEmpty();
});

it('usa respaldo local en storage/app/private/evidencias_local cuando Google Drive aun no esta configurado en entorno local y permite corregir o revertir preservando audit_log', function () {
    config([
        'services.google_drive.client_id' => null,
        'services.google_drive.client_secret' => null,
        'services.google_drive.refresh_token' => null,
    ]);

    $captura = UploadedFile::fake()->image('voucher_whatsapp.png');

    // 1. Registro inicial con respaldo local automatico
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.pagos.registrar', $this->pago->id), [
            'voucher_numero' => 'REC-100',
            'voucher_fecha' => '2026-04-12',
            'evidencia' => $captura,
        ])
        ->assertRedirect();

    $this->pago->refresh();
    $primerDriveId = $this->pago->evidencia_drive_id;

    // Orden de carpetas: Año / Taller / Grado y sección, y el archivo empieza por el apellido
    expect($primerDriveId)->toStartWith("local:{$this->anioActivo->anio}/{$this->tallerCarp->nombre}/1ro A/CHÁVEZ")
        ->and($primerDriveId)->toContain(' - S ')
        ->and($primerDriveId)->toContain(' - 12-04-2026 - Rec REC-100.png')
        ->and($this->pago->evidencia_estado)->toBe('sincronizado')
        ->and($this->pago->evidencia_temp_path)->toBeNull()
        ->and(Storage::disk('local')->allFiles('evidencias_temp'))->toBeEmpty()
        ->and(Storage::disk('local')->allFiles('evidencias_local'))->toHaveCount(1);

    // El Jefe del taller puede visualizar el voucher respaldado
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->get(route('talleres.pagos.evidencia', $this->pago->id))
        ->assertOk();

    // 2. Reemplazo de voucher en anio activo exige motivo y NO borra el archivo anterior
    $nuevoPdf = UploadedFile::fake()->create('voucher_corregido.pdf', 80, 'application/pdf');

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->post(route('talleres.pagos.corregir', $this->pago->id), [
            'voucher_numero' => 'REC-101',
            'voucher_fecha' => '2026-04-13',
            'motivo' => 'Se adjuntó captura borrosa; se reemplaza por escaneo nítido',
            'evidencia' => $nuevoPdf,
        ])
        ->assertRedirect();

    $this->pago->refresh();
    expect($this->pago->voucher_numero)->toBe('REC-101')
        ->and($this->pago->evidencia_drive_id)->not->toBe($primerDriveId)
        ->and(Storage::disk('local')->allFiles('evidencias_local'))->toHaveCount(2);

    $auditReemplazo = DB::table('audit_log')
        ->where('accion', 'reemplazar_voucher_pago')
        ->where('tabla', 'pagos_estudiante')
        ->where('registro_id', (string) $this->pago->id)
        ->first();

    expect($auditReemplazo)->not->toBeNull()
        ->and(json_decode((string) $auditReemplazo->antes, true)['evidencia_drive_id'])->toBe($primerDriveId);

    // 3. Reversion a deuda exige motivo obligatorio y preserva la evidencia en audit_log
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.revertir', $this->pago->id), [
            'motivo' => '',
        ])
        ->assertUnprocessable();

    $segundoDriveId = $this->pago->evidencia_drive_id;

    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.revertir', $this->pago->id), [
            'motivo' => 'Deshacer asignación por alumno homónimo en Modo Lote',
        ])
        ->assertOk()
        ->assertJsonPath('pago.estado', 'deuda');

    $this->pago->refresh();
    expect($this->pago->estado)->toBe('deuda')
        ->and($this->pago->voucher_numero)->toBeNull()
        ->and($this->pago->voucher_fecha)->toBeNull()
        ->and($this->pago->evidencia_drive_id)->toBeNull()
        // El voucher revertido no se borra: se mueve a la carpeta Revertidos del servidor
        ->and(Storage::disk('local')->allFiles('evidencias_local'))->toHaveCount(2)
        ->and(Storage::disk('local')->allFiles("evidencias_local/{$this->anioActivo->anio}/Revertidos"))->toHaveCount(1)
        ->and(DB::table('audit_log')->where('accion', 'archivar_voucher_revertido')->where('registro_id', (string) $this->pago->id)->exists())->toBeTrue();

    $auditReversion = DB::table('audit_log')
        ->where('accion', 'revertir_pago_a_deuda')
        ->where('tabla', 'pagos_estudiante')
        ->where('registro_id', (string) $this->pago->id)
        ->first();

    expect($auditReversion)->not->toBeNull()
        ->and(json_decode((string) $auditReversion->antes, true)['evidencia_drive_id'])->toBe($segundoDriveId);
});

it('genera nombres legibles sin huecos con campos opcionales vacios y actualiza la carpeta en Drive si renombran el taller sin duplicarla', function () {
    config([
        'services.google_drive.client_id' => 'fake-client-id',
        'services.google_drive.client_secret' => 'fake-client-secret',
        'services.google_drive.refresh_token' => 'fake-refresh-token',
        'services.google_drive.root_folder_id' => 'root_fijo_sigi',
    ]);

    // Simulamos que el Admin renombro el taller en el catalogo despues de haber creado antes su carpeta en Drive
    $this->tallerCarp->update(['nombre' => 'Ebanistería Industrial']);

    $solicitudesCapturadas = [];

    Http::fake(function (Request $request) use (&$solicitudesCapturadas) {
        $solicitudesCapturadas[] = $request;
        $url = $request->url();

        if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'ya29.fake', 'expires_in' => 3600], 200);
        }

        if ($request->method() === 'GET' && str_contains($url, 'drive/v3/files')) {
            $q = (string) ($request->data()['q'] ?? '');
            if (str_contains($q, "name='{$this->anioActivo->anio}'")) {
                return Http::response(['files' => [['id' => 'folder_anio_2026', 'name' => (string) $this->anioActivo->anio]]], 200);
            }
            if (str_contains($q, "key='sigi_taller_id'")) {
                // Google Drive devuelve la carpeta existente con el nombre antiguo gracias a sigi_taller_id
                return Http::response([
                    'files' => [[
                        'id' => 'folder_taller_mismo_id',
                        'name' => 'CARP - Carpintería',
                        'appProperties' => ['sigi_taller_id' => (string) $this->tallerCarp->id],
                    ]],
                ], 200);
            }
        }

        if ($request->method() === 'PATCH' && str_contains($url, 'drive/v3/files/folder_taller_mismo_id')) {
            return Http::response(['id' => 'folder_taller_mismo_id', 'name' => 'Ebanistería Industrial'], 200);
        }

        // Carpeta de sección y búsqueda de nombre repetido: aún no existen
        if ($request->method() === 'GET' && str_contains($url, 'drive/v3/files')) {
            return Http::response(['files' => []], 200);
        }
        if ($request->method() === 'POST' && str_contains($url, 'drive/v3/files?fields=id')) {
            return Http::response(['id' => 'folder_seccion_1A'], 200);
        }

        if ($request->method() === 'POST' && str_contains($url, 'upload/drive/v3/files')) {
            return Http::response(['id' => 'drive_voucher_sin_opcionales_777', 'name' => 'ok.pdf'], 200);
        }

        return Http::response(['error' => 'unexpected_call', 'url' => $url, 'method' => $request->method()], 500);
    });

    $pdfSinOpcionales = UploadedFile::fake()->create('escaneo.pdf', 90, 'application/pdf');

    // Solo enviamos monto_pagado y evidencia (voucher_numero y voucher_fecha vacios)
    $this->actingAs($this->jefeCarp)
        ->withSession([
            'rol_activo' => Permisos::ROL_JEFE_TALLER,
            'anio_escolar_id' => $this->anioActivo->id,
        ])
        ->postJson(route('talleres.pagos.registrar', $this->pago->id), [
            'monto_pagado' => 50.00,
            'evidencia' => $pdfSinOpcionales,
        ])
        ->assertOk();

    $this->pago->refresh();
    expect($this->pago->evidencia_drive_id)->toBe('drive_voucher_sin_opcionales_777')
        ->and($this->pago->evidencia_estado)->toBe('sincronizado');

    $patchCarpeta = collect($solicitudesCapturadas)->first(
        fn ($r) => $r->method() === 'PATCH' && str_contains($r->url(), 'folder_taller_mismo_id')
    );
    expect($patchCarpeta)->not->toBeNull()
        ->and($patchCarpeta->data()['name'])->toBe('Ebanistería Industrial');

    $carpetaSeccion = collect($solicitudesCapturadas)->first(
        fn ($r) => $r->method() === 'POST' && str_contains($r->url(), 'drive/v3/files?fields=id')
    );
    expect($carpetaSeccion?->data()['name'])->toBe('1ro A')
        ->and($carpetaSeccion?->data()['parents'])->toBe(['folder_taller_mismo_id']);

    $subidaMultipart = collect($solicitudesCapturadas)->first(
        fn ($r) => $r->method() === 'POST' && str_contains($r->url(), 'upload/drive/v3/files')
    );
    expect($subidaMultipart)->not->toBeNull();
    $cuerpo = $subidaMultipart->body();

    // Nombre legible: APELLIDOS, NOMBRES - Concepto - S monto - fecha (sin número de recibo si no lo hay)
    preg_match('/\{"name".*?\}\}/', $cuerpo, $m);
    $meta = json_decode($m[0] ?? '{}', true);
    expect($meta['name'] ?? '')->toMatch('/^CHÁVEZ, LUCÍA - Cuota Materiales - S 50\.00 - \d{2}-\d{2}-\d{4}\.pdf$/u')
        ->and($meta['parents'] ?? [])->toBe(['folder_seccion_1A']);
});

it('al revertir un pago con voucher en Google Drive lo mueve a la carpeta Revertidos sin borrarlo', function () {
    config([
        'services.google_drive.client_id' => 'fake-client-id',
        'services.google_drive.client_secret' => 'fake-client-secret',
        'services.google_drive.refresh_token' => 'fake-refresh-token',
        'services.google_drive.root_folder_id' => 'root_fijo_sigi',
    ]);

    $this->pago->update([
        'estado' => 'pagado',
        'monto_pagado' => 50.00,
        'voucher_fecha' => now()->toDateString(),
        'evidencia_drive_id' => 'drive_voucher_123',
        'evidencia_nombre' => 'voucher.pdf',
        'evidencia_estado' => 'sincronizado',
    ]);

    $llamadas = [];
    Http::fake(function (Request $request) use (&$llamadas) {
        $llamadas[] = $request->method().' '.$request->url();
        $url = $request->url();
        if (str_starts_with($url, 'https://oauth2.googleapis.com/token')) {
            return Http::response(['access_token' => 'ya29.fake'], 200);
        }
        if ($request->method() === 'GET' && str_contains($url, 'files/drive_voucher_123')) {
            return Http::response(['parents' => ['carpeta_taller_original']], 200);
        }
        if ($request->method() === 'GET' && str_contains($url, 'drive/v3/files')) {
            $q = (string) ($request->data()['q'] ?? '');

            return Http::response(['files' => [['id' => str_contains($q, "name='Revertidos'") ? 'carpeta_revertidos' : 'carpeta_revertidos_anio', 'name' => 'x']]], 200);
        }
        if ($request->method() === 'PATCH' && str_contains($url, 'files/drive_voucher_123')) {
            return Http::response(['id' => 'drive_voucher_123'], 200);
        }
        if ($request->method() === 'DELETE') {
            return Http::response([], 500);
        }

        return Http::response(['error' => 'unexpected_call'], 500);
    });

    $this->actingAs($this->jefeCarp)
        ->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioActivo->id])
        ->postJson(route('talleres.pagos.revertir', $this->pago->id), ['motivo' => 'Alumno equivocado'])
        ->assertOk();

    $mover = collect($llamadas)->first(fn ($l) => str_starts_with($l, 'PATCH') && str_contains($l, 'drive_voucher_123'));
    expect($mover)->not->toBeNull()
        ->and($mover)->toContain('addParents=carpeta_revertidos&')
        ->and($mover)->toContain('removeParents=carpeta_taller_original')
        ->and(collect($llamadas)->contains(fn ($l) => str_starts_with($l, 'DELETE')))->toBeFalse()
        ->and($this->pago->fresh()->evidencia_drive_id)->toBeNull();
});

it('ordena los vouchers de años anteriores en su carpeta y no pisa archivos con el mismo nombre', function () {
    config(['services.google_drive.client_id' => null, 'services.google_drive.refresh_token' => null]);

    $pago = PagoEstudiante::create([
        'es_pago_anio_anterior' => true,
        'estudiante_id' => $this->inscripcion->estudiante_id,
        'anio_recaudacion_id' => $this->anioActivo->id,
        'anio_correspondiente' => $this->anioActivo->anio - 1,
        'grado_correspondiente_id' => $this->sec1A->grado_id,
        'concepto_libre_nombre' => 'Cuota: materiales/2025',
        'monto' => 20,
        'monto_pagado' => 20,
        'estado' => 'pagado',
        'voucher_fecha' => '2026-05-10',
    ]);
    $servicio = app(AlmacenamientoEvidenciaDriveService::class);
    $estudiante = ['apellido_paterno' => 'Chávez', 'apellido_materno' => null, 'nombres' => 'Lucía'];

    $rutas = [];
    foreach ([1, 2] as $n) {
        Storage::disk('local')->put("evidencias_temp/x/v{$n}.jpg", 'img');
        $rutas[] = $servicio->subirDesdeTemporal($pago, "evidencias_temp/x/v{$n}.jpg", (int) $this->anioActivo->anio, 'X', null, null, $estudiante);
    }

    $base = "local:{$this->anioActivo->anio}/Pagos de años anteriores/CHÁVEZ, LUCÍA - Cuota materiales 2025 - S 20.00 - 10-05-2026";
    expect($rutas)->toBe(["{$base}.jpg", "{$base} (2).jpg"]);
});

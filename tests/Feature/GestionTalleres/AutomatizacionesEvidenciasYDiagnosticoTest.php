<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\GestionTalleres\Jobs\SubirEvidenciaDriveJob;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\Shared\Services\AuditoriaService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function () {
    Storage::fake('local');
    Queue::fake();
    $this->seed(DatabaseSeeder::class);

    $anio = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();
    $seccion = Seccion::create([
        'anio_escolar_id' => $anio->id,
        'grado_id' => Grado::query()->where('numero', 1)->firstOrFail()->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $taller = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $concepto = ConceptoPago::create([
        'anio_escolar_id' => $anio->id, 'taller_id' => $taller->id,
        'nombre' => 'Cuota', 'monto' => 30, 'orden' => 1, 'activo' => true,
    ]);

    $this->crearPago = function (string $dni, array $evidencia) use ($anio, $seccion, $taller, $concepto): PagoEstudiante {
        $est = Estudiante::create(['apellido_paterno' => 'Prueba', 'nombres' => 'Alumno', 'tipo_documento' => 'dni', 'numero_documento' => $dni]);
        $mat = Matricula::create(['estudiante_id' => $est->id, 'anio_escolar_id' => $anio->id, 'seccion_id' => $seccion->id, 'tipo' => 'nuevo', 'estado' => 'matriculado']);
        $ins = InscripcionTaller::create(['matricula_id' => $mat->id, 'estudiante_id' => $est->id, 'anio_escolar_id' => $anio->id, 'taller_id' => $taller->id, 'origen' => 'primera_asignacion']);

        return PagoEstudiante::create(['inscripcion_id' => $ins->id, 'concepto_pago_id' => $concepto->id, 'monto' => 30, 'estado' => 'deuda', ...$evidencia]);
    };
});

it('reencola evidencias con error y las pendientes atascadas, pero no las recientes ni las que perdieron su archivo', function () {
    Storage::disk('local')->put('evidencias/a.jpg', 'x');
    Storage::disk('local')->put('evidencias/b.jpg', 'x');
    Storage::disk('local')->put('evidencias/c.jpg', 'x');

    $conError = ($this->crearPago)('70000001', ['evidencia_estado' => 'error_subida', 'evidencia_temp_path' => 'evidencias/a.jpg']);
    $atascada = ($this->crearPago)('70000002', ['evidencia_estado' => 'pendiente_subida', 'evidencia_temp_path' => 'evidencias/b.jpg']);
    $reciente = ($this->crearPago)('70000003', ['evidencia_estado' => 'pendiente_subida', 'evidencia_temp_path' => 'evidencias/c.jpg']);
    $sinArchivo = ($this->crearPago)('70000004', ['evidencia_estado' => 'error_subida', 'evidencia_temp_path' => 'evidencias/no-existe.jpg']);

    DB::table('pagos_estudiante')->where('id', $atascada->id)->update(['updated_at' => now()->subHours(5)]);

    $this->artisan('sigi:reintentar-evidencias')
        ->expectsOutputToContain('Evidencias reencoladas: 2')
        ->assertSuccessful();

    Queue::assertPushed(SubirEvidenciaDriveJob::class, 2);
    Queue::assertPushed(SubirEvidenciaDriveJob::class, fn ($job) => $job->pagoEstudianteId === $conError->id);
    Queue::assertPushed(SubirEvidenciaDriveJob::class, fn ($job) => $job->pagoEstudianteId === $atascada->id);
    Queue::assertNotPushed(SubirEvidenciaDriveJob::class, fn ($job) => in_array($job->pagoEstudianteId, [$reciente->id, $sinArchivo->id], true));

    expect($conError->fresh()->evidencia_estado)->toBe('pendiente_subida')
        ->and($sinArchivo->fresh()->evidencia_estado)->toBe('error_subida');
});

it('ejecuta el diagnóstico sin modificar datos', function () {
    $antes = DB::table('audit_log')->count();

    $this->artisan('sigi:diagnostico')->expectsOutputToContain('Base de datos');

    expect(DB::table('audit_log')->count())->toBe($antes);
});

it('el diagnóstico avisa si Google rechaza las credenciales de Drive', function () {
    config()->set('services.google_drive.client_id', 'cliente');
    config()->set('services.google_drive.client_secret', 'secreto');
    config()->set('services.google_drive.refresh_token', 'vencido');
    Http::fake(['https://oauth2.googleapis.com/token' => Http::response(['error' => 'invalid_grant'], 400)]);

    $this->artisan('sigi:diagnostico')
        ->expectsOutputToContain('Google rechazó las credenciales (invalid_grant)')
        ->assertExitCode(1);
});

it('el diagnóstico muestra la cuenta de Google Drive cuando la conexión funciona', function () {
    config()->set('services.google_drive.client_id', 'cliente');
    config()->set('services.google_drive.client_secret', 'secreto');
    config()->set('services.google_drive.refresh_token', 'vigente');
    Http::fake([
        'https://oauth2.googleapis.com/token' => Http::response(['access_token' => 'ya29.fake'], 200),
        'https://www.googleapis.com/drive/v3/about*' => Http::response(['user' => ['emailAddress' => 'sigi@colegio.edu.pe']], 200),
    ]);

    $this->artisan('sigi:diagnostico')->expectsOutputToContain('conectado · cuenta sigi@colegio.edu.pe');
});

it('programa el reintento de evidencias cada hora', function () {
    $this->artisan('schedule:list')->expectsOutputToContain('sigi:reintentar-evidencias');
});

it('guarda en audit_log nombres de acción largos sin recortarlos', function () {
    AuditoriaService::registrar('reactivar_estudiante_desde_salidas_taller', 'inscripciones_taller');

    expect(DB::table('audit_log')->latest('id')->value('accion'))->toBe('reactivar_estudiante_desde_salidas_taller');
});

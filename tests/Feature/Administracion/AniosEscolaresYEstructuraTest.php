<?php

use App\Modules\Administracion\Events\AnioEscolarCerrado;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anio2026 = AnioEscolar::query()->where('anio', 2026)->firstOrFail();
});

it('planifica un anio con secciones A-G, exige cerrar el anio activo antes de activar otro y emite AnioEscolarCerrado al cerrar', function () {
    Event::fake([AnioEscolarCerrado::class]);

    // 1. Planificar 2027 con secciones iniciales A..G en 1ro..5to (35 secciones)
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.store'), [
            'anio' => 2027,
            'fecha_apertura' => '2027-03-01',
            'generar_secciones_base' => true,
        ])
        ->assertRedirect();

    $anio2027 = AnioEscolar::query()->where('anio', 2027)->firstOrFail();
    expect($anio2027->estado)->toBe('planificado')
        ->and(Seccion::query()->where('anio_escolar_id', $anio2027->id)->count())->toBe(35);

    // 2. Intentar activar 2027 mientras 2026 sigue activo -> rechazado limpiamente
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.activar', $anio2027->id))
        ->assertSessionHasErrors('anio_escolar');

    expect($anio2027->fresh()->estado)->toBe('planificado')
        ->and(AnioEscolar::query()->where('estado', 'activo')->count())->toBe(1);

    // 3. Cerrar 2026 -> pasa a cerrado y emite AnioEscolarCerrado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.cerrar', $this->anio2026->id), [
            'fecha_cierre' => '2026-12-22',
            'motivo' => 'Clausura del año escolar 2026',
        ])
        ->assertRedirect();

    expect($this->anio2026->fresh()->estado)->toBe('cerrado')
        ->and($this->anio2026->fresh()->fecha_cierre?->toDateString())->toBe('2026-12-22');

    Event::assertDispatched(AnioEscolarCerrado::class, fn (AnioEscolarCerrado $e) => $e->anioEscolarId === $this->anio2026->id);

    // 4. Ahora si se puede activar 2027 como unico activo
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.activar', $anio2027->id))
        ->assertRedirect();

    expect($anio2027->fresh()->estado)->toBe('activo')
        ->and(AnioEscolar::query()->where('estado', 'activo')->count())->toBe(1);

    // 5. Un anio cerrado jamas puede volver a activarse
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.activar', $this->anio2026->id))
        ->assertSessionHasErrors('anio_escolar');
});

it('permite cerrar directamente un anio anterior al activo en estado planificado sin cerrar el activo, pero rechaza cerrar un anio futuro planificado', function () {
    Event::fake([AnioEscolarCerrado::class]);

    // Registrar 2025 (anterior al 2026 activo) en estado planificado para carga historica
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.store'), [
            'anio' => 2025,
            'generar_secciones_base' => true,
        ])
        ->assertRedirect();

    // Registrar tambien 2027 (futuro respecto al 2026 activo) en estado planificado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.store'), [
            'anio' => 2027,
            'generar_secciones_base' => false,
        ])
        ->assertRedirect();

    $anio2025 = AnioEscolar::query()->where('anio', 2025)->firstOrFail();
    $anio2027 = AnioEscolar::query()->where('anio', 2027)->firstOrFail();

    // Cerrar 2027 (futuro planificado) -> rechazado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.cerrar', $anio2027->id), [
            'fecha_cierre' => '2027-12-20',
        ])
        ->assertSessionHasErrors('anio_escolar');

    expect($anio2027->fresh()->estado)->toBe('planificado');

    // Cerrar 2025 (anterior al 2026 activo) -> permitido directamente manteniendo 2026 activo
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.anios.cerrar', $anio2025->id), [
            'fecha_cierre' => '2025-12-20',
            'motivo' => 'Cierre de carga histórica 2025',
        ])
        ->assertRedirect();

    expect($anio2025->fresh()->estado)->toBe('cerrado')
        ->and($this->anio2026->fresh()->estado)->toBe('activo');

    Event::assertDispatched(AnioEscolarCerrado::class, fn (AnioEscolarCerrado $e) => $e->anioEscolarId === $anio2025->id);
});

it('configura grados y secciones editables por anio y bloquea cambios de secciones cuando el anio esta cerrado', function () {
    $gradoPrimero = Grado::query()->where('numero', 1)->firstOrFail();

    // Editar denominacion de grado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->put(route('administracion.grados.update', $gradoPrimero->id), [
            'nombre' => '1ro Sec',
            'activo' => true,
        ])
        ->assertRedirect();

    expect($gradoPrimero->fresh()->nombre)->toBe('1ro Sec');

    // Crear seccion individual H y lote A..G en 2026 (activo)
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.secciones.lote', $this->anio2026->id), [
            'letra_hasta' => 'G',
        ])
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.secciones.store', $this->anio2026->id), [
            'grado_id' => $gradoPrimero->id,
            'letra' => 'h',
        ])
        ->assertRedirect();

    $seccionH = Seccion::query()
        ->where('anio_escolar_id', $this->anio2026->id)
        ->where('grado_id', $gradoPrimero->id)
        ->where('letra', 'H')
        ->firstOrFail();

    // Editar letra a I y desactivar sin borrar
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->put(route('administracion.secciones.update', [$this->anio2026->id, $seccionH->id]), [
            'letra' => 'I',
            'activo' => false,
        ])
        ->assertRedirect();

    expect($seccionH->fresh()->letra)->toBe('I')
        ->and($seccionH->fresh()->activo)->toBeFalse();

    // En un anio cerrado, cualquier intento de crear o editar secciones recibe 403 por anio.editable
    $anioCerrado = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-20',
    ]);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN, 'anio_escolar_id' => $this->anio2026->id])
        ->post(route('administracion.secciones.store', $anioCerrado->id), [
            'grado_id' => $gradoPrimero->id,
            'letra' => 'A',
        ])
        ->assertForbidden();
});

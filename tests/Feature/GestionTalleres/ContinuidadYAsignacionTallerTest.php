<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\DirectorioTalleresService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Services\MatricularEstudianteService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);

    $this->usuario = Usuario::query()->where('usuario', 'admin')->firstOrFail();
    $this->anio2025 = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-20',
    ]);
    $this->anio2026 = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $grado1 = Grado::query()->where('numero', 1)->firstOrFail();
    $grado2 = Grado::query()->where('numero', 2)->firstOrFail();

    $this->sec1A_2025 = Seccion::create([
        'anio_escolar_id' => $this->anio2025->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->sec1A_2026 = Seccion::create([
        'anio_escolar_id' => $this->anio2026->id,
        'grado_id' => $grado1->id,
        'letra' => 'A',
        'activo' => true,
    ]);
    $this->sec2A_2026 = Seccion::create([
        'anio_escolar_id' => $this->anio2026->id,
        'grado_id' => $grado2->id,
        'letra' => 'A',
        'activo' => true,
    ]);

    $this->tallerCarp = Taller::query()->where('codigo', 'CARP')->firstOrFail();
    $this->tallerElec = Taller::query()->where('codigo', 'ELEC')->firstOrFail();
});

it('hereda automaticamente el ultimo taller cursado al matricular alumnos antiguos y congela la foto del monto de cada concepto activo', function () {
    // Conceptos vigentes en 2026 para Carpinteria
    $cMateriales = ConceptoPago::create([
        'anio_escolar_id' => $this->anio2026->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Cuota de Materiales',
        'monto' => 45.50,
        'orden' => 1,
        'activo' => true,
    ]);
    $cMantenimiento = ConceptoPago::create([
        'anio_escolar_id' => $this->anio2026->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Mantenimiento de Maquinaria',
        'monto' => 20.00,
        'orden' => 2,
        'activo' => true,
    ]);
    ConceptoPago::create([
        'anio_escolar_id' => $this->anio2026->id,
        'taller_id' => $this->tallerCarp->id,
        'nombre' => 'Concepto Inactivo',
        'monto' => 99.00,
        'orden' => 3,
        'activo' => false,
    ]);

    // Historial del estudiante en 2025 (1ro A -> Carpinteria)
    $est = Estudiante::create([
        'apellido_paterno' => 'Mamani',
        'apellido_materno' => 'Quispe',
        'nombres' => 'Diego',
        'tipo_documento' => 'dni',
        'numero_documento' => '76112233',
    ]);
    $mat2025 = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anio2025->id,
        'seccion_id' => $this->sec1A_2025->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    InscripcionTaller::create([
        'matricula_id' => $mat2025->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anio2025->id,
        'taller_id' => $this->tallerCarp->id,
        'origen' => 'primera_asignacion',
        'asignado_por' => $this->usuario->id,
    ]);

    // Al ratificarlo en 2026 (2do A), dispara EstudianteMatriculado -> listener hereda Carpinteria
    $matricularService = app(MatricularEstudianteService::class);
    $mat2026 = $matricularService->matricular([
        'anio_escolar_id' => $this->anio2026->id,
        'seccion_id' => $this->sec2A_2026->id,
        'tipo' => 'ratificacion',
        'apellido_paterno' => 'Mamani',
        'apellido_materno' => 'Quispe',
        'nombres' => 'Diego',
        'tipo_documento' => 'dni',
        'numero_documento' => '76112233',
    ], $est);

    $ins2026 = InscripcionTaller::query()
        ->where('estudiante_id', $est->id)
        ->where('anio_escolar_id', $this->anio2026->id)
        ->first();

    expect($ins2026)->not->toBeNull()
        ->and($ins2026->matricula_id)->toBe($mat2026->id)
        ->and($ins2026->taller_id)->toBe($this->tallerCarp->id)
        ->and($ins2026->origen)->toBe('heredado')
        ->and($ins2026->asignado_por)->toBeNull();

    $pagos = PagoEstudiante::query()
        ->where('inscripcion_id', $ins2026->id)
        ->orderBy('concepto_pago_id')
        ->get();

    expect($pagos)->toHaveCount(2)
        ->and((float) $pagos[0]->monto)->toBe(45.50)
        ->and($pagos[0]->estado)->toBe('deuda')
        ->and((float) $pagos[1]->monto)->toBe(20.00);

    // Si despues la Subdirectora sube el monto del concepto a 60.00, la foto del alumno ya inscrito permanece en 45.50
    $cMateriales->update(['monto' => 60.00]);
    expect((float) $pagos[0]->fresh()->monto)->toBe(45.50)
        ->and($cMantenimiento->id)->toBeGreaterThan(0);
});

it('deja a ingresantes de 1ro y traslados sin historial listos para primera_asignacion por la Subdirectora', function () {
    ConceptoPago::create([
        'anio_escolar_id' => $this->anio2026->id,
        'taller_id' => $this->tallerElec->id,
        'nombre' => 'Cuota Anual Electricidad',
        'monto' => 35.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $matricularService = app(MatricularEstudianteService::class);
    $matIngresante = $matricularService->matricular([
        'anio_escolar_id' => $this->anio2026->id,
        'seccion_id' => $this->sec1A_2026->id,
        'tipo' => 'nuevo',
        'apellido_paterno' => 'Condori',
        'nombres' => 'Valeria',
        'tipo_documento' => 'dni',
        'numero_documento' => '78990011',
    ]);

    expect(
        InscripcionTaller::query()
            ->where('estudiante_id', $matIngresante->estudiante_id)
            ->where('anio_escolar_id', $this->anio2026->id)
            ->exists()
    )->toBeFalse();

    $pendientes = app(DirectorioTalleresService::class)->estudiantesPendientesAsignacion($this->anio2026->id);
    expect($pendientes)->toHaveCount(1)
        ->and($pendientes[0]['estudiante_id'])->toBe((int) $matIngresante->estudiante_id);

    // Subdirectora asigna Electricidad (primera_asignacion)
    $this->actingAs($this->usuario)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->post(route('talleres.inscripciones.store'), [
            'anio_escolar_id' => $this->anio2026->id,
            'estudiante_id' => $matIngresante->estudiante_id,
            'taller_id' => $this->tallerElec->id,
        ])
        ->assertRedirect();

    $ins = InscripcionTaller::query()
        ->where('estudiante_id', $matIngresante->estudiante_id)
        ->where('anio_escolar_id', $this->anio2026->id)
        ->firstOrFail();

    expect($ins->origen)->toBe('primera_asignacion')
        ->and($ins->taller_id)->toBe($this->tallerElec->id)
        ->and($ins->asignado_por)->toBe($this->usuario->id)
        ->and($ins->pagos()->count())->toBe(1)
        ->and((float) $ins->pagos()->first()->monto)->toBe(35.00);
});

it('oculta de Asignacion Inicial a estudiantes trasladados o retirados y los gestiona en Trasladados y Retirados con taller opcional', function () {
    $matricularService = app(MatricularEstudianteService::class);
    $matTrasladada = $matricularService->matricular([
        'anio_escolar_id' => $this->anio2026->id,
        'seccion_id' => $this->sec1A_2026->id,
        'tipo' => 'nuevo',
        'estado' => 'trasladado',
        'apellido_paterno' => 'Ticona',
        'apellido_materno' => 'Cruz',
        'nombres' => 'Yesenia Carolina',
        'tipo_documento' => 'dni',
        'numero_documento' => '70000023',
        'codigo_siagie' => '00000070000023',
    ]);

    $directorio = app(DirectorioTalleresService::class);
    $pendientes = $directorio->estudiantesPendientesAsignacion($this->anio2026->id);

    // No debe figurar en Asignacion Inicial activa, sino en Trasladados y Retirados
    expect($pendientes)->toHaveCount(0);

    $this->actingAs($this->usuario)
        ->withSession([
            'rol_activo' => Permisos::ROL_SUBDIRECTORA,
            'anio_escolar_id' => $this->anio2026->id,
        ])
        ->put(route('talleres.trasladados-retirados.taller', $matTrasladada->id), [
            'taller_id' => $this->tallerCarp->id,
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $ins = InscripcionTaller::query()
        ->where('estudiante_id', $matTrasladada->estudiante_id)
        ->where('anio_escolar_id', $this->anio2026->id)
        ->firstOrFail();

    expect($ins->taller_id)->toBe($this->tallerCarp->id);

    $buscadorHistorial = $directorio->directorioBuscadorHistorial($this->usuario, $this->anio2026->id);
    $idsEnBuscador = array_map(fn (array $item) => $item['estudiante_id'], $buscadorHistorial);

    expect($idsEnBuscador)->toContain((int) $matTrasladada->estudiante_id);
});

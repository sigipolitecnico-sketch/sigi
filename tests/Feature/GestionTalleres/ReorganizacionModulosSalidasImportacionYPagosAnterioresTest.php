<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Excel as ExcelFormat;
use Maatwebsite\Excel\Facades\Excel;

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
    $this->tallerMpro = Taller::query()->where('codigo', 'MPRO')->firstOrFail();

    $this->concElec = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'nombre' => 'Cuota Materiales Electricidad',
        'monto' => 40.00,
        'orden' => 1,
        'activo' => true,
    ]);

    $this->concMpro = ConceptoPago::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerMpro->id,
        'nombre' => 'Cuota Materiales Mecánica',
        'monto' => 50.00,
        'orden' => 1,
        'activo' => true,
    ]);
});

/**
 * @param  list<list<mixed>>  $filas
 */
function xlsxSubdireccionTalleres(array $filas, string $nombre = 'talleres_siagie.xlsx'): UploadedFile
{
    $export = new class($filas) implements FromArray
    {
        public function __construct(
            private readonly array $filas,
        ) {}

        public function array(): array
        {
            return $this->filas;
        }
    };

    return UploadedFile::fake()->createWithContent($nombre, Excel::raw($export, ExcelFormat::XLSX));
}

it('importa masivamente estudiantes desde Subdireccion de Talleres compatible con reporte SIAGIE creando faltantes en Oficina, actualizando cambios de taller y salidas', function () {
    // Alumno previo en Electricidad que en el nuevo Excel SIAGIE cambio a Mecanica de Produccion
    $estCambio = Estudiante::create([
        'apellido_paterno' => 'QUISPE',
        'apellido_materno' => 'MAMANI',
        'nombres' => 'CARLOS DANIEL',
        'tipo_documento' => 'dni',
        'numero_documento' => '75112233',
        'codigo_siagie' => '00000075112233',
        'estado' => 'activo',
    ]);
    $matCambio = Matricula::create([
        'estudiante_id' => $estCambio->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec1A->id,
        'tipo' => 'nuevo',
        'estado' => 'matriculado',
    ]);
    $insCambio = InscripcionTaller::create([
        'matricula_id' => $matCambio->id,
        'estudiante_id' => $estCambio->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'primera_asignacion',
    ]);

    $moduloElec = 'MANTENIMIENTO PREVENTIVO DE CIRCUITOS ELÉCTRICOS DOMICILIARIOS';

    $filasSiagie = [
        ['', '', '', '', '', '', '', '', '', '', '', '', 'FECHA DE EMISIÓN', 'HORA'],
        ['Estudiantes por grado, sección y especialidad ocupacional - 2026', '', '', '', '', '', '', '', '', '', '', '', '20/10/2026', '10:48:05'],
        ['', 'CÓDIGO MODULAR', 'INSTITUCIÓN EDUCATIVA', 'MODALIDAD', 'GRADO', 'NIVEL', 'TURNO', 'SECCIÓN'],
        ['', '0636019-0', 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA', 'Educación Básica Regular', 'PRIMERO', 'Secundaria', 'MAÑANA', 'A'],
        ['ÍTEM', 'ESTUDIANTE', '', '', '', '', '', '', '', '', '', '', 'ESPECIALIDAD OCUPACIONAL', 'MÓDULO FORMATIVO'],
        ['', 'TIPO DE DOCUMENTO', 'NÚMERO DE DOCUMENTO', 'VALIDADO CON RENIEC', 'CÓDIGO DEL ESTUDIANTE', 'APELLIDO PATERNO', 'APELLIDO MATERNO', 'NOMBRES', 'SEXO', 'FECHA DE NACIMIENTO', 'EDAD (AL 31 DE MARZO)', 'ESTADO DE MATRÍCULA', '', ''],
        // 1. Alumno que Oficina aun no habia matriculado (NO TIENE DNI, tiene SIAGIE 14 digitos)
        ['1', '', '', 'NO TIENE', '23021971700099', 'CASTILLO', 'TORRES', 'SAMUEL FELIPE', 'Hombre', '20/01/2014', '12', 'DEFINITIVA', 'ELECTRICIDAD', $moduloElec],
        // 2. Alumno existente que cambia de taller en bloque (ELEC -> MPRO)
        ['2', 'DNI', '75112233', 'VALIDADO', '00000075112233', 'QUISPE', 'MAMANI', 'CARLOS DANIEL', 'Hombre', '10/02/2014', '12', 'DEFINITIVA', 'MECÁNICA DE PRODUCCIÓN', 'SOLDADURA BÁSICA'],
        // 3. Alumno TRASLADADO sin taller en SIAGIE -> taller opcional ("Sin taller registrado")
        ['3', 'DNI', '70000022', 'VALIDADO', '00000070000022', 'GALLARDO', 'CUÑA', 'LEANDRO FAUSTO', 'Hombre', '05/12/2013', '12', 'TRASLADADO', '', ''],
    ];

    $sesion = [
        'rol_activo' => Permisos::ROL_SUBDIRECTORA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    // Descarga plantilla propia de Talleres
    $this->actingAs($this->admin)
        ->withSession($sesion)
        ->get(route('talleres.importar.plantilla'))
        ->assertOk();

    // Previsualiza reporte SIAGIE
    $prev = $this->actingAs($this->admin)
        ->withSession($sesion)
        ->post(route('talleres.importar.previsualizar'), [
            'archivo' => xlsxSubdireccionTalleres($filasSiagie),
        ]);

    $prev->assertRedirect();

    $loteId = null;
    $this->actingAs($this->admin)
        ->withSession($sesion)
        ->get((string) $prev->headers->get('Location'))
        ->assertOk()
        ->assertInertia(function (AssertableInertia $page) use (&$loteId) {
            $page->component('GestionTalleres/Importar/Index')
                ->where('previsualizacion.total_filas', 3)
                ->where('previsualizacion.validas', 3)
                ->where('previsualizacion.con_errores', 0)
                ->where('previsualizacion.nuevas_asignaciones', 1)
                ->where('previsualizacion.cambios_taller', 1)
                ->where('previsualizacion.salidas_sincronizadas', 1);

            $loteId = $page->toArray()['props']['previsualizacion']['lote_id'] ?? null;
        });

    $this->actingAs($this->admin)
        ->withSession($sesion)
        ->post(route('talleres.importar.confirmar'), [
            'lote_id' => $loteId,
        ])
        ->assertRedirect(route('talleres.index'));

    // 1. Samuel fue creado y matriculado en Oficina via contrato + asignado a Electricidad con su cuota
    $samuel = Estudiante::query()->where('codigo_siagie', '23021971700099')->firstOrFail();
    $insSamuel = InscripcionTaller::query()->where('estudiante_id', $samuel->id)->where('anio_escolar_id', $this->anioActivo->id)->firstOrFail();
    expect($insSamuel->taller_id)->toBe($this->tallerElec->id)
        ->and(PagoEstudiante::query()->where('inscripcion_id', $insSamuel->id)->where('concepto_pago_id', $this->concElec->id)->exists())->toBeTrue();

    // 2. Carlos cambio de Electricidad a Mecanica registrando CambioTaller
    expect($insCambio->fresh()->taller_id)->toBe($this->tallerMpro->id)
        ->and(CambioTaller::query()->where('inscripcion_id', $insCambio->id)->count())->toBe(1);

    // 3. Leandro quedo matriculado como 'trasladado' sin taller obligatorio
    $leandro = Estudiante::query()->where('numero_documento', '70000022')->firstOrFail();
    $matLander = Matricula::query()->where('estudiante_id', $leandro->id)->where('anio_escolar_id', $this->anioActivo->id)->firstOrFail();
    expect($matLander->estado)->toBe('trasladado');

    // 4. Modulos formativos registrados automaticamente por Taller + Grado
    expect(ModuloFormativo::query()->where('anio_escolar_id', $this->anioActivo->id)->where('taller_id', $this->tallerElec->id)->where('grado_id', $this->grado1->id)->value('nombre'))
        ->toBe($moduloElec);
});

it('gestiona Trasladados y Retirados ocultandolos de listas activas y del Jefe de Taller, con taller opcional editable y reactivacion bloqueada en anio cerrado', function () {
    AsignacionJefeTaller::create([
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'usuario_id' => $this->admin->id,
        'fecha_inicio' => '2026-03-01',
    ]);

    $est = Estudiante::create([
        'apellido_paterno' => 'Vargas',
        'apellido_materno' => 'Luna',
        'nombres' => 'Adriana',
        'tipo_documento' => 'dni',
        'numero_documento' => '76223344',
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

    $sesionSub = [
        'rol_activo' => Permisos::ROL_SUBDIRECTORA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];
    $sesionJefe = [
        'rol_activo' => Permisos::ROL_JEFE_TALLER,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    // 1. Subdirectora marca a Adriana como RETIRADA con fecha y dejando el campo de taller vacio:
    //    NUNCA se borra el taller que ya tenia (Electricidad).
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->post(route('talleres.trasladados-retirados.store'), [
            'matricula_id' => $mat->id,
            'situacion' => 'retirado',
            'fecha_salida' => '2026-06-15',
            'taller_id' => null,
            'motivo' => 'Retiro reportado por apoderado',
        ])
        ->assertRedirect();

    expect($mat->fresh()->estado)->toBe('retirado')
        ->and($est->fresh()->estado)->toBe('retirado')
        ->and($est->fresh()->fecha_salida?->toDateString())->toBe('2026-06-15');

    // 2. Desaparece de la lista activa del taller para el Jefe de Taller y para Subdirectora
    $this->actingAs($this->admin)
        ->withSession($sesionJefe)
        ->get(route('talleres.show', $this->tallerElec->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('metricas.inscritos', 0)
            ->has('inscripciones', 0)
        );

    // Jefe de Taller no tiene permiso para entrar al apartado de Trasladados y Retirados
    $this->actingAs($this->admin)
        ->withSession($sesionJefe)
        ->get(route('talleres.trasladados-retirados.index'))
        ->assertForbidden();

    // 3. Figura en Trasladados y Retirados conservando su taller y permite corregir el taller de referencia despues
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->get(route('talleres.trasladados-retirados.index'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->has('salidas', 1)
            ->where('salidas.0.taller_id', $this->tallerElec->id)
            ->where('resumen.retirados', 1)
            ->where('resumen.sin_taller', 0)
        );

    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->put(route('talleres.trasladados-retirados.taller', $mat->id), [
            'taller_id' => $this->tallerElec->id,
        ])
        ->assertRedirect();

    // 4. Reactivar matricula en anio abierto la devuelve a 'matriculado' y a la lista activa del taller
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->post(route('talleres.trasladados-retirados.reactivar', $mat->id), [
            'motivo' => 'Retorno autorizado en año escolar abierto',
        ])
        ->assertRedirect();

    expect($mat->fresh()->estado)->toBe('matriculado')
        ->and($est->fresh()->estado)->toBe('activo');

    $this->actingAs($this->admin)
        ->withSession($sesionJefe)
        ->get(route('talleres.show', $this->tallerElec->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('metricas.inscritos', 1)
            ->has('inscripciones', 1)
        );

    // 5. En anio escolar cerrado: bloquea estrictamente registrar salidas o reactivar estudiantes
    $this->anioActivo->update(['estado' => 'cerrado', 'fecha_cierre' => '2026-12-20']);

    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->post(route('talleres.trasladados-retirados.store'), [
            'matricula_id' => $mat->id,
            'situacion' => 'trasladado',
            'fecha_salida' => '2026-12-21',
        ])
        ->assertForbidden();
});

it('registra pagos puntuales de anios anteriores en el historial individual sumandolos al Total Recaudado del anio activo con desglose y PDF', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Huamán',
        'apellido_materno' => 'Soto',
        'nombres' => 'Valeria',
        'tipo_documento' => 'dni',
        'numero_documento' => '74889911',
        'estado' => 'activo',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec3A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);
    $ins = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'heredado',
    ]);
    // Cuota del anio actual (40.00) pagada
    PagoEstudiante::create([
        'inscripcion_id' => $ins->id,
        'concepto_pago_id' => $this->concElec->id,
        'monto' => 40.00,
        'monto_pagado' => 40.00,
        'estado' => 'pagado',
        'voucher_fecha' => '2026-03-15',
    ]);

    $sesionSub = [
        'rol_activo' => Permisos::ROL_SUBDIRECTORA,
        'anio_escolar_id' => $this->anioActivo->id,
    ];

    // Registra un pago puntual correspondiente a 2024 (cuando cursaba 1ro en Electricidad) por S/ 35.00
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), [
            'anio_correspondiente' => 2024,
            'grado_correspondiente_id' => $this->grado1->id,
            'taller_correspondiente_id' => $this->tallerElec->id,
            'concepto_nombre' => 'Regularización Materiales 2024',
            'monto_pagado' => 35.00,
            'voucher_fecha' => '2026-05-10',
            'voucher_numero' => 'REC-2024-99',
            'cuenta_en_estadisticas' => '1',
        ])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    // 1. El Total Recaudado del anio activo 2026 suma 40.00 + 35.00 = 75.00 y expone el desglose de 2024
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->get(route('talleres.listado'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('metricas.monto_recaudado', 75)
            ->where('metricas.recaudado_anios_anteriores', 35)
            ->where('metricas.regularizaciones_anteriores.0.anio_correspondiente', 2024)
            ->where('metricas.regularizaciones_anteriores.0.monto', 35)
            ->where('metricas.con_pago', 1)
            ->where('metricas.sin_registro', 0)
        );

    // 2. El historial individual en pantalla muestra ambos periodos (2026 y 2024) con la etiqueta de recaudacion en 2026
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->get(route('talleres.estudiantes.historial', $est->id))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ficha.totales.total_pagado', 75)
            ->where('ficha.totales.anios_cursados', 2)
            ->where('ficha.periodos.0.anio', 2026)
            ->where('ficha.periodos.1.anio', 2024)
            ->where('ficha.periodos.1.pagos.0.concepto', 'Regularización Materiales 2024')
            ->where('ficha.periodos.1.pagos.0.es_pago_anio_anterior', true)
            ->where('ficha.periodos.1.pagos.0.anio_recaudacion', 2026)
        );

    // 3. Descarga de ficha historica en PDF incluye la regularizacion de 2024
    $this->actingAs($this->admin)
        ->withSession($sesionSub)
        ->get(route('talleres.estudiantes.ficha-deudas', $est->id))
        ->assertOk()
        ->assertHeader('content-type', 'application/pdf');
});

it('la Subdirectora debe decidir si un pago de anio anterior cuenta en estadisticas y puede editarlo despues', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Rojas',
        'nombres' => 'Kevin',
        'tipo_documento' => 'dni',
        'numero_documento' => '74112299',
        'estado' => 'activo',
    ]);
    $sesionSub = ['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioActivo->id];
    $datos = [
        'anio_correspondiente' => 2025,
        'grado_correspondiente_id' => $this->grado1->id,
        'taller_correspondiente_id' => $this->tallerElec->id,
        'concepto_nombre' => 'Cuota 2025',
        'monto_pagado' => 20.00,
        'voucher_fecha' => '2026-05-10',
    ];

    // Sin decidir: no se registra
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), $datos)
        ->assertSessionHasErrors('cuenta_en_estadisticas');

    // Decide que NO cuenta: no suma al Total recaudado
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), [...$datos, 'cuenta_en_estadisticas' => '0'])
        ->assertSessionHasNoErrors();
    $pago = PagoEstudiante::query()->where('estudiante_id', $est->id)->where('es_pago_anio_anterior', true)->firstOrFail();
    expect($pago->cuenta_en_estadisticas)->toBeFalse();

    $this->actingAs($this->admin)->withSession($sesionSub)->get(route('talleres.listado'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('metricas.recaudado_anios_anteriores', 0));

    // El Jefe de Taller no puede editarlo
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioActivo->id])
        ->put(route('talleres.pagos-anteriores.update', $pago->id), [...$datos, 'cuenta_en_estadisticas' => '1'])
        ->assertForbidden();

    // La Subdirectora lo edita: cambia el monto y decide que SI cuenta
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->put(route('talleres.pagos-anteriores.update', $pago->id), [...$datos, 'monto_pagado' => 25.50, 'cuenta_en_estadisticas' => '1'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $pago->refresh();
    expect((float) $pago->monto_pagado)->toBe(25.5)
        ->and($pago->cuenta_en_estadisticas)->toBeTrue()
        ->and(DB::table('audit_log')->where('accion', 'editar_pago_anio_anterior')->where('registro_id', (string) $pago->id)->exists())->toBeTrue();

    $this->actingAs($this->admin)->withSession($sesionSub)->get(route('talleres.listado'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('metricas.recaudado_anios_anteriores', 25.5));

    $this->actingAs($this->admin)->withSession($sesionSub)->get(route('talleres.estudiantes.historial', $est->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ficha.periodos.0.pagos.0.cuenta_en_estadisticas', true)
            ->where('ficha.periodos.0.pagos.0.anio_recaudacion_abierto', true)
        );
});

it('la Subdirectora registra la cuota de un anio anterior como deuda individual con el taller de ese anio y figura en Deudores hasta que se paga', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Arias',
        'nombres' => 'Alvaro',
        'tipo_documento' => 'dni',
        'numero_documento' => '74556677',
        'estado' => 'activo',
    ]);
    $mat = Matricula::create([
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'seccion_id' => $this->sec3A->id,
        'tipo' => 'ratificacion',
        'estado' => 'matriculado',
    ]);
    $ins = InscripcionTaller::create([
        'matricula_id' => $mat->id,
        'estudiante_id' => $est->id,
        'anio_escolar_id' => $this->anioActivo->id,
        'taller_id' => $this->tallerElec->id,
        'origen' => 'heredado',
    ]);
    // Cuota del año actual en Electricidad: pagada
    PagoEstudiante::create([
        'inscripcion_id' => $ins->id,
        'concepto_pago_id' => $this->concElec->id,
        'monto' => 40.00,
        'monto_pagado' => 40.00,
        'estado' => 'pagado',
        'voucher_fecha' => '2026-03-15',
    ]);
    $sesionSub = ['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioActivo->id];
    $datos = [
        'anio_correspondiente' => 2025,
        'grado_correspondiente_id' => $this->grado1->id,
        'taller_correspondiente_id' => $this->tallerMpro->id, // en 2025 estaba en otro taller
        'concepto_nombre' => 'Cuota Comité de Taller 2025',
        'monto_cuota' => 220.00,
        'monto_pagado' => 0,
        'cuenta_en_estadisticas' => '1',
    ];

    // Registra la deuda 2025 (sin pago ni fecha)
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), $datos)
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $deuda = PagoEstudiante::query()->where('estudiante_id', $est->id)->where('es_pago_anio_anterior', true)->sole();
    expect($deuda->estado)->toBe('deuda')
        ->and((float) $deuda->monto)->toBe(220.0)
        ->and($deuda->monto_pagado)->toBeNull()
        ->and($deuda->voucher_fecha)->toBeNull()
        ->and((int) $deuda->taller_correspondiente_id)->toBe($this->tallerMpro->id);

    // Aparece en Deudores, en la fila de su taller actual, con el nombre del taller de 2025
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.deudores.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('deudores.0.estudiante_id', $est->id)
            ->where('deudores.0.monto_pendiente', 220)
            ->where('deudores.0.conceptos_adeudados.0.nombre', 'Cuota Comité de Taller 2025 ('.$this->tallerMpro->nombre.')')
        );

    // En el historial figura en el periodo 2025 como deuda
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.estudiantes.historial', $est->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ficha.periodos.1.anio', 2025)
            ->where('ficha.periodos.1.pagos.0.estado', 'deuda')
            ->where('ficha.periodos.1.pagos.0.saldo_pendiente', 220)
            ->where('ficha.totales.total_deuda', 220)
        );

    // Paga una parte: queda parcial y sigue en Deudores con el saldo
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->put(route('talleres.pagos-anteriores.update', $deuda->id), [...$datos, 'monto_pagado' => 120, 'voucher_fecha' => '2026-06-01'])
        ->assertSessionHasNoErrors();
    expect($deuda->refresh()->estado)->toBe('parcial');

    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.deudores.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('deudores.0.monto_pendiente', 100));

    // Termina de pagar: sale de Deudores y lo pagado suma al taller de 2025
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->put(route('talleres.pagos-anteriores.update', $deuda->id), [...$datos, 'monto_pagado' => 220, 'voucher_fecha' => '2026-06-20'])
        ->assertSessionHasNoErrors();
    expect($deuda->refresh()->estado)->toBe('pagado');

    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.deudores.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('totales.deudores', 0));
});

it('no permite que lo pagado de una cuota de anio anterior supere el monto de la cuota', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Mamani',
        'nombres' => 'Miguel',
        'tipo_documento' => 'dni',
        'numero_documento' => '74556688',
        'estado' => 'activo',
    ]);
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioActivo->id])
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), [
            'anio_correspondiente' => 2025,
            'grado_correspondiente_id' => $this->grado1->id,
            'monto_cuota' => 100,
            'monto_pagado' => 150,
            'cuenta_en_estadisticas' => '1',
        ])
        ->assertSessionHasErrors('monto_pagado');

    expect(PagoEstudiante::query()->where('estudiante_id', $est->id)->count())->toBe(0);
});

it('la Subdirectora anula con motivo una cuota de anio anterior registrada por error: no se borra, sale de Deudores y no se puede editar', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Quispe',
        'nombres' => 'Rosa',
        'tipo_documento' => 'dni',
        'numero_documento' => '74556699',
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
    $sesionSub = ['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioActivo->id];
    $datos = [
        'anio_correspondiente' => 2025,
        'grado_correspondiente_id' => $this->grado1->id,
        'taller_correspondiente_id' => $this->tallerElec->id,
        'concepto_nombre' => 'Cuota Comité de Taller 2025',
        'monto_cuota' => 150,
        'monto_pagado' => 0,
        'cuenta_en_estadisticas' => '1',
    ];
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), $datos);
    $cuota = PagoEstudiante::query()->where('estudiante_id', $est->id)->where('es_pago_anio_anterior', true)->sole();

    // El Jefe de Taller no puede anular
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_JEFE_TALLER, 'anio_escolar_id' => $this->anioActivo->id])
        ->post(route('talleres.pagos-anteriores.anular', $cuota->id), ['motivo' => 'No estaba en el colegio'])
        ->assertForbidden();

    // Sin motivo no se anula
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.pagos-anteriores.anular', $cuota->id), ['motivo' => ''])
        ->assertSessionHasErrors('motivo');

    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.pagos-anteriores.anular', $cuota->id), ['motivo' => 'En 2025 no estaba en el colegio'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $cuota->refresh();
    expect($cuota->estado)->toBe('anulado')
        ->and($cuota->motivo_anulacion)->toBe('En 2025 no estaba en el colegio')
        ->and($cuota->anulado_por)->toBe($this->admin->id)
        ->and(DB::table('audit_log')->where('accion', 'anular_cuota_anio_anterior')->where('registro_id', (string) $cuota->id)->exists())->toBeTrue();

    // Ya no figura en Deudores, pero sí en el historial como anulada
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.deudores.index'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('totales.deudores', 0));
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.estudiantes.historial', $est->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ficha.periodos.1.pagos.0.estado', 'anulado')
            ->where('ficha.periodos.1.pagos.0.motivo_anulacion', 'En 2025 no estaba en el colegio')
            ->where('ficha.totales.total_deuda', 0)
        );

    // Una cuota anulada no se edita
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->put(route('talleres.pagos-anteriores.update', $cuota->id), [...$datos, 'monto_pagado' => 150])
        ->assertSessionHasErrors('pago');
    expect($cuota->refresh()->estado)->toBe('anulado');
});

it('la Subdirectora registra la devolucion de una cuota de anio anterior y queda en el historial de ese anio', function () {
    $est = Estudiante::create([
        'apellido_paterno' => 'Torres',
        'nombres' => 'Lucas',
        'tipo_documento' => 'dni',
        'numero_documento' => '74556611',
        'estado' => 'activo',
    ]);
    $sesionSub = ['rol_activo' => Permisos::ROL_SUBDIRECTORA, 'anio_escolar_id' => $this->anioActivo->id];
    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.estudiantes.pagos-anteriores.store', $est->id), [
            'anio_correspondiente' => 2025,
            'grado_correspondiente_id' => $this->grado1->id,
            'taller_correspondiente_id' => $this->tallerMpro->id,
            'concepto_nombre' => 'Cuota Comité de Taller 2025',
            'monto_cuota' => 220,
            'monto_pagado' => 220,
            'voucher_fecha' => '2026-04-02',
            'cuenta_en_estadisticas' => '1',
        ]);
    $cuota = PagoEstudiante::query()->where('estudiante_id', $est->id)->where('es_pago_anio_anterior', true)->sole();

    $this->actingAs($this->admin)->withSession($sesionSub)
        ->post(route('talleres.pagos.devolucion', $cuota->id), [
            'monto' => '220.00',
            'fecha' => '2026-05-02',
            'motivo' => 'Pagó la cuota 2025 dos veces',
            'sigue_debiendo' => '0',
        ])
        ->assertSessionHasNoErrors();

    $cuota->refresh();
    expect((float) $cuota->monto_pagado)->toBe(0.0)->and($cuota->estado)->toBe('pagado');

    // Lo devuelto deja de contar en la recaudación de años anteriores
    $this->actingAs($this->admin)->withSession($sesionSub)->get(route('talleres.listado'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('metricas.recaudado_anios_anteriores', 0));

    $this->actingAs($this->admin)->withSession($sesionSub)
        ->get(route('talleres.estudiantes.historial', $est->id))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('ficha.periodos.0.anio', 2025)
            ->where('ficha.periodos.0.pagos.0.devoluciones.0.monto', 220)
            ->where('ficha.periodos.0.pagos.0.devoluciones.0.motivo', 'Pagó la cuota 2025 dos veces')
        );
});

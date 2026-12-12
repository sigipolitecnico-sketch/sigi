<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;

final class DirectorioTalleresService
{
    public function __construct(
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
    ) {}

    /**
     * Resumen general de los talleres visibles para el usuario en el anio seleccionado.
     * Excluye estudiantes trasladados o retirados de las listas operativas activas
     * y suma al Total Recaudado los pagos individuales de anios anteriores registrados en este anio.
     *
     * @return array{
     *   talleres: list<array<string, mixed>>,
     *   metricas: array<string, mixed>
     * }
     */
    public function resumenDelAnio(Authorizable&Authenticatable $usuario, int $anioEscolarId): array
    {
        $visibles = $this->accesoTalleres->talleresVisibles($usuario, $anioEscolarId);
        $matriculasNoAnuladas = $anioEscolarId > 0
            ? $this->estudiantesLookup->matriculasNoAnuladasDelAnio($anioEscolarId)
            : [];

        $trasladadosRetiradosCount = ($usuario->can('talleres.asignar_taller') || $usuario->can('talleres.cambiar_taller'))
            ? count(array_filter($matriculasNoAnuladas, fn (array $m) => in_array($m['estado'], ['trasladado', 'retirado'], true)))
            : 0;

        $pagosAniosAnterioresQuery = $anioEscolarId > 0
            ? PagoEstudiante::query()
                ->where('es_pago_anio_anterior', true)
                ->where('cuenta_en_estadisticas', true)
                ->where('anio_recaudacion_id', $anioEscolarId)
                ->whereIn('estado', ['pagado', 'parcial'])
            : null;

        $idsVisibles = array_map(fn (array $t) => (int) $t['id'], $visibles);
        if ($pagosAniosAnterioresQuery !== null && ! $usuario->can('talleres.ver_todos')) {
            if ($idsVisibles === []) {
                $pagosAniosAnteriores = collect();
            } else {
                $pagosAniosAnteriores = $pagosAniosAnterioresQuery->whereIn('taller_correspondiente_id', $idsVisibles)->get();
            }
        } else {
            $pagosAniosAnteriores = $pagosAniosAnterioresQuery !== null ? $pagosAniosAnterioresQuery->get() : collect();
        }

        $recaudadoAnterioresPorTaller = [];
        $desgloseAnterioresPorAnio = [];
        $totalRecaudadoAnteriores = 0.0;

        foreach ($pagosAniosAnteriores as $pa) {
            $abonado = (float) ($pa->monto_pagado ?? $pa->monto);
            $totalRecaudadoAnteriores += $abonado;

            if ($pa->taller_correspondiente_id !== null) {
                $tCorrId = (int) $pa->taller_correspondiente_id;
                $recaudadoAnterioresPorTaller[$tCorrId] = ($recaudadoAnterioresPorTaller[$tCorrId] ?? 0.0) + $abonado;
            }

            $anioCorr = (int) ($pa->anio_correspondiente ?? 0);
            if (! isset($desgloseAnterioresPorAnio[$anioCorr])) {
                $desgloseAnterioresPorAnio[$anioCorr] = [
                    'anio_correspondiente' => $anioCorr,
                    'cantidad' => 0,
                    'monto' => 0.0,
                ];
            }
            $desgloseAnterioresPorAnio[$anioCorr]['cantidad']++;
            $desgloseAnterioresPorAnio[$anioCorr]['monto'] = round($desgloseAnterioresPorAnio[$anioCorr]['monto'] + $abonado, 2);
        }

        krsort($desgloseAnterioresPorAnio);
        $regularizacionesAnteriores = array_values($desgloseAnterioresPorAnio);

        if ($anioEscolarId <= 0 || $visibles === []) {
            $pendientes = $usuario->can('talleres.asignar_taller') && $anioEscolarId > 0
                ? count($this->estudiantesPendientesAsignacion($anioEscolarId))
                : 0;

            return [
                'talleres' => [],
                'metricas' => [
                    'talleres_visibles' => count($visibles),
                    'estudiantes_inscritos' => 0,
                    'pendientes_asignacion' => $pendientes,
                    'trasladados_retirados' => $trasladadosRetiradosCount,
                    'con_pago' => 0,
                    'pago_completo' => 0,
                    'pago_parcial' => 0,
                    'sin_registro' => 0,
                    'estudiantes_con_deuda' => 0,
                    'monto_recaudado' => round($totalRecaudadoAnteriores, 2),
                    'recaudado_anios_anteriores' => round($totalRecaudadoAnteriores, 2),
                    'regularizaciones_anteriores' => $regularizacionesAnteriores,
                ],
            ];
        }

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->whereIn('taller_id', $idsVisibles)
            ->get();

        $matriculasMapa = $this->estudiantesLookup->matriculasPorIds(
            $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all()
        );

        // Solo contabilizar estudiantes activos ('matriculado'); ocultar trasladados y retirados de las listas activas
        $inscripcionesActivas = $inscripciones->filter(function (InscripcionTaller $ins) use ($matriculasMapa) {
            $mat = $matriculasMapa[(int) $ins->matricula_id] ?? null;

            return $mat !== null && $mat['estado'] === 'matriculado';
        })->values();

        $conceptos = ConceptoPago::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->whereIn('taller_id', $idsVisibles)
            ->get();

        $conceptosPorId = $conceptos->keyBy('id');

        $pagos = $inscripcionesActivas->isEmpty()
            ? collect()
            : PagoEstudiante::query()
                ->where('es_pago_anio_anterior', false)
                ->whereIn('inscripcion_id', $inscripcionesActivas->pluck('id')->all())
                ->get();

        $pagosPorInscripcion = $pagos->groupBy('inscripcion_id');
        $inscripcionesPorTaller = $inscripcionesActivas->groupBy('taller_id');
        $conceptosPorTaller = $conceptos->groupBy('taller_id');
        $modulosCountPorTaller = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->whereIn('taller_id', $idsVisibles)
            ->where('activo', true)
            ->get()
            ->groupBy('taller_id');

        $totalInscritos = 0;
        $totalConPago = 0;
        $totalPagoCompleto = 0;
        $totalPagoParcial = 0;
        $totalSinRegistro = 0;
        $totalEstudiantesConDeuda = 0;
        $totalRecaudadoAnio = 0.0;

        $tarjetas = [];

        foreach ($visibles as $taller) {
            $tId = (int) $taller['id'];
            $insTaller = $inscripcionesPorTaller->get($tId, collect());
            $concTaller = $conceptosPorTaller->get($tId, collect());
            $concActivosCount = $concTaller->where('activo', true)->count();

            $recaudadoTaller = (float) ($recaudadoAnterioresPorTaller[$tId] ?? 0.0);
            $recaudadoPropioAnio = 0.0;
            $pagoCompletoTaller = 0;
            $pagoParcialTaller = 0;
            $sinRegistroTaller = 0;
            $conDeudaTaller = 0;

            foreach ($insTaller as $ins) {
                $pagosIns = $pagosPorInscripcion->get($ins->id, collect())
                    ->filter(function (PagoEstudiante $p) use ($conceptosPorId, $tId) {
                        /** @var ConceptoPago|null $c */
                        $c = $conceptosPorId->get($p->concepto_pago_id);

                        return $c !== null
                            && (int) $c->taller_id === $tId
                            && ($c->activo || in_array($p->estado, ['pagado', 'parcial'], true));
                    });

                $abonadoAlumno = 0.0;
                $tieneDeuda = false;

                foreach ($pagosIns as $p) {
                    if ($p->estado === 'pagado') {
                        $abonadoAlumno += (float) ($p->monto_pagado ?? $p->monto);
                    } elseif ($p->estado === 'parcial') {
                        $abonadoAlumno += (float) ($p->monto_pagado ?? 0);
                        if ($p->saldoPendiente() > 0) {
                            $tieneDeuda = true;
                        }
                    } elseif ($p->estado === 'deuda') {
                        $tieneDeuda = true;
                    }
                }

                $recaudadoPropioAnio += $abonadoAlumno;

                if ($abonadoAlumno > 0 && ! $tieneDeuda) {
                    $pagoCompletoTaller++;
                } elseif ($abonadoAlumno > 0 && $tieneDeuda) {
                    $pagoParcialTaller++;
                    $conDeudaTaller++;
                } else {
                    $sinRegistroTaller++;
                    if ($tieneDeuda) {
                        $conDeudaTaller++;
                    }
                }
            }

            $recaudadoTotalTaller = $recaudadoPropioAnio + $recaudadoTaller;
            $conPagoTaller = $pagoCompletoTaller + $pagoParcialTaller;
            $inscritosCount = $insTaller->count();

            $totalInscritos += $inscritosCount;
            $totalConPago += $conPagoTaller;
            $totalPagoCompleto += $pagoCompletoTaller;
            $totalPagoParcial += $pagoParcialTaller;
            $totalSinRegistro += $sinRegistroTaller;
            $totalEstudiantesConDeuda += $conDeudaTaller;
            $totalRecaudadoAnio += $recaudadoPropioAnio;

            $tarjetas[] = [
                'id' => $tId,
                'codigo' => $taller['codigo'],
                'nombre' => $taller['nombre'],
                'activo' => $taller['activo'],
                'inscritos_count' => $inscritosCount,
                'con_pago_count' => $conPagoTaller,
                'pago_completo_count' => $pagoCompletoTaller,
                'pago_parcial_count' => $pagoParcialTaller,
                'sin_registro_count' => $sinRegistroTaller,
                'al_dia_count' => $pagoCompletoTaller,
                'con_deuda_count' => $conDeudaTaller,
                'conceptos_activos_count' => $concActivosCount,
                'modulos_activos_count' => $modulosCountPorTaller->get($tId, collect())->count(),
                'monto_recaudado' => round($recaudadoTotalTaller, 2),
                'recaudado_anios_anteriores' => round($recaudadoTaller, 2),
            ];
        }

        $pendientesAsignacion = $usuario->can('talleres.asignar_taller')
            ? count($this->estudiantesPendientesAsignacion($anioEscolarId))
            : 0;

        return [
            'talleres' => $tarjetas,
            'metricas' => [
                'talleres_visibles' => count($visibles),
                'estudiantes_inscritos' => $totalInscritos,
                'pendientes_asignacion' => $pendientesAsignacion,
                'trasladados_retirados' => $trasladadosRetiradosCount,
                'con_pago' => $totalConPago,
                'pago_completo' => $totalPagoCompleto,
                'pago_parcial' => $totalPagoParcial,
                'sin_registro' => $totalSinRegistro,
                'estudiantes_con_deuda' => $totalEstudiantesConDeuda,
                'monto_recaudado' => round($totalRecaudadoAnio + $totalRecaudadoAnteriores, 2),
                'recaudado_anios_anteriores' => round($totalRecaudadoAnteriores, 2),
                'regularizaciones_anteriores' => $regularizacionesAnteriores,
            ],
        ];
    }

    /**
     * Estudiantes activos ('matriculado') en el anio que aun no tienen taller asignado
     * (excluyendo trasladados y retirados, que se gestionan en su apartado dedicado).
     *
     * @return list<array<string, mixed>>
     */
    public function estudiantesPendientesAsignacion(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return [];
        }

        $matriculasActivas = array_values(array_filter(
            $this->estudiantesLookup->matriculasNoAnuladasDelAnio($anioEscolarId),
            fn (array $m) => $m['estado'] === 'matriculado',
        ));

        if ($matriculasActivas === []) {
            return [];
        }

        $conTallerSet = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->whereNotNull('taller_id')
            ->pluck('estudiante_id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        $pendientes = array_values(array_filter(
            $matriculasActivas,
            fn (array $m) => ! $conTallerSet->has((int) $m['estudiante_id']),
        ));

        if ($pendientes === []) {
            return [];
        }

        $estudianteIds = array_map(fn (array $m) => (int) $m['estudiante_id'], $pendientes);
        $matriculaIds = array_map(fn (array $m) => (int) $m['matricula_id'], $pendientes);

        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);
        $mapaMatriculas = $this->estudiantesLookup->matriculasPorIds($matriculaIds);
        $mapaContactos = $this->estudiantesLookup->contactosApoderados($estudianteIds);

        return collect($pendientes)
            ->map(function (array $m) use ($mapaEstudiantes, $mapaMatriculas, $mapaContactos) {
                $estId = (int) $m['estudiante_id'];
                $matId = (int) $m['matricula_id'];
                $est = $mapaEstudiantes[$estId] ?? null;
                $mat = $mapaMatriculas[$matId] ?? null;
                $apo = $mapaContactos[$estId] ?? null;

                return [
                    'matricula_id' => $matId,
                    'estudiante_id' => $estId,
                    'nombre_completo' => $est['nombre_completo'] ?? "Estudiante #{$estId}",
                    'tipo_documento' => $est['tipo_documento'] ?? null,
                    'numero_documento' => $est['numero_documento'] ?? null,
                    'codigo_siagie' => $est['codigo_siagie'] ?? null,
                    'seccion_id' => (int) ($mat['seccion_id'] ?? $m['seccion_id']),
                    'grado_id' => (int) ($mat['grado_id'] ?? 0),
                    'grado_numero' => (int) ($mat['grado_numero'] ?? 99),
                    'grado' => (string) ($mat['grado'] ?? ''),
                    'seccion' => (string) ($mat['seccion'] ?? $m['seccion'] ?? ''),
                    'tipo_matricula' => (string) ($mat['tipo'] ?? 'nuevo'),
                    'estado_matricula' => 'matriculado',
                    'apoderado' => $apo['apoderado'] ?? null,
                    'apoderado_telefono' => $apo['telefono'] ?? null,
                ];
            })
            ->sortBy(fn (array $item) => sprintf(
                '%02d-%s-%s',
                $item['grado_numero'],
                $item['seccion'],
                mb_strtolower($item['nombre_completo']),
            ))
            ->values()
            ->all();
    }

    /**
     * Cuántos alumnos tiene cada taller en cada sección del año. Sirve para que los filtros de
     * Grado y Sección muestren solo las opciones que realmente tienen alumnos en ese taller.
     *
     * @param  list<int>|null  $tallerIds  null = todos los talleres
     * @return array<int, array<int, int>> taller_id => [seccion_id => cantidad]
     */
    public function alumnosPorTallerYSeccion(int $anioEscolarId, ?array $tallerIds = null): array
    {
        if ($anioEscolarId <= 0 || $tallerIds === []) {
            return [];
        }

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->whereNotNull('taller_id')
            ->when($tallerIds !== null, fn ($q) => $q->whereIn('taller_id', $tallerIds))
            ->get(['matricula_id', 'taller_id']);

        $matriculas = $this->estudiantesLookup->matriculasPorIds($inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all());

        $conteo = [];
        foreach ($inscripciones as $ins) {
            $mat = $matriculas[(int) $ins->matricula_id] ?? null;
            if ($mat === null || ($mat['estado'] ?? '') === 'anulada') {
                continue;
            }
            $tallerId = (int) $ins->taller_id;
            $seccionId = (int) $mat['seccion_id'];
            $conteo[$tallerId][$seccionId] = ($conteo[$tallerId][$seccionId] ?? 0) + 1;
        }

        return $conteo;
    }

    /**
     * Obtiene el detalle operativo completo de un taller para un anio escolar.
     * Solo incluye estudiantes activos ('matriculado') y expone los 3 estados visuales:
     * 'pago' (Pagó), 'pago_parcial' (Pago parcial) y 'sin_registro' (Sin registro).
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function detalleTaller(int $tallerId, int $anioEscolarId, array $filtros = []): array
    {
        $tallerInfo = $this->talleresCatalogo->talleresPorIds([$tallerId])[$tallerId] ?? [
            'id' => $tallerId,
            'codigo' => 'TALL',
            'nombre' => 'Taller Técnico',
            'activo' => true,
        ];

        $grados = $this->anioEscolarService->gradosActivos();
        $mapaGrados = collect($grados)->keyBy('id');

        $modulos = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->get()
            ->map(function (ModuloFormativo $m) use ($mapaGrados) {
                $grado = $mapaGrados->get((int) $m->grado_id);

                return [
                    'id' => (int) $m->id,
                    'grado_id' => (int) $m->grado_id,
                    'grado_numero' => (int) ($grado['numero'] ?? 99),
                    'grado' => (string) ($grado['nombre'] ?? ''),
                    'nombre' => (string) $m->nombre,
                    'descripcion' => $m->descripcion,
                    'activo' => (bool) $m->activo,
                ];
            })
            ->sortBy('grado_numero')
            ->values()
            ->all();

        $conceptosModelos = ConceptoPago::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        $conceptos = $conceptosModelos->map(function (ConceptoPago $c) use ($mapaGrados) {
            $gradoIds = array_values(array_filter(array_map('intval', is_array($c->grado_ids) ? $c->grado_ids : []), fn (int $id) => $id > 0));

            $etiquetas = [];
            foreach ($gradoIds as $gId) {
                $g = $mapaGrados->get($gId);
                if ($g) {
                    $etiquetas[] = (string) $g['nombre'];
                }
            }

            return [
                'id' => (int) $c->id,
                'nombre' => (string) $c->nombre,
                'monto' => (float) $c->monto,
                'orden' => (int) $c->orden,
                'activo' => (bool) $c->activo,
                'grado_ids' => $gradoIds,
                'alcance_etiqueta' => $etiquetas !== [] ? implode(', ', $etiquetas) : 'Todos los grados',
            ];
        })->values()->all();

        $conceptosDelTallerMapa = $conceptosModelos->keyBy('id');

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->get();

        $estudianteIds = $inscripciones->pluck('estudiante_id')->map(fn ($id) => (int) $id)->all();
        $matriculaIds = $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all();
        $inscripcionIds = $inscripciones->pluck('id')->map(fn ($id) => (int) $id)->all();

        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);
        $mapaMatriculas = $this->estudiantesLookup->matriculasPorIds($matriculaIds);
        $mapaContactos = $this->estudiantesLookup->contactosApoderados($estudianteIds);

        $pagosPorInscripcion = $inscripcionIds === []
            ? collect()
            : PagoEstudiante::query()
                ->where('es_pago_anio_anterior', false)
                ->whereIn('inscripcion_id', $inscripcionIds)
                ->get()
                ->groupBy('inscripcion_id');

        $recaudadoAnterioresTaller = $anioEscolarId > 0
            ? (float) PagoEstudiante::query()
                ->where('es_pago_anio_anterior', true)
                ->where('cuenta_en_estadisticas', true)
                ->where('anio_recaudacion_id', $anioEscolarId)
                ->where('taller_correspondiente_id', $tallerId)
                ->whereIn('estado', ['pagado', 'parcial'])
                ->sum(DB::raw('COALESCE(monto_pagado, monto)'))
            : 0.0;

        $cambiosModelos = $inscripcionIds === []
            ? collect()
            : CambioTaller::query()
                ->whereIn('inscripcion_id', $inscripcionIds)
                ->orderByDesc('id')
                ->get();

        $talleresInvolucradosIds = $cambiosModelos
            ->flatMap(fn (CambioTaller $c) => [(int) $c->taller_origen_id, (int) $c->taller_destino_id])
            ->unique()
            ->values()
            ->all();
        $mapaTalleres = $this->talleresCatalogo->talleresPorIds($talleresInvolucradosIds);

        $seccionesCambiosIds = $cambiosModelos
            ->flatMap(fn (CambioTaller $c) => array_filter([(int) $c->seccion_origen_id, (int) $c->seccion_destino_id]))
            ->unique()
            ->values()
            ->all();
        $mapaSeccionesCambios = $this->anioEscolarService->seccionesPorIds($seccionesCambiosIds);

        $cambiosPorInscripcion = $cambiosModelos->groupBy('inscripcion_id');

        $comunicacionesConteo = $estudianteIds === []
            ? collect()
            : ComunicacionApoderado::query()
                ->where('anio_escolar_id', $anioEscolarId)
                ->whereIn('estudiante_id', $estudianteIds)
                ->selectRaw('estudiante_id, count(*) as total')
                ->groupBy('estudiante_id')
                ->pluck('total', 'estudiante_id');

        $buscar = mb_strtolower(trim((string) ($filtros['buscar'] ?? '')));
        $gradoFiltro = isset($filtros['grado_id']) && is_numeric($filtros['grado_id']) ? (int) $filtros['grado_id'] : 0;
        $seccionFiltro = isset($filtros['seccion_id']) && is_numeric($filtros['seccion_id']) ? (int) $filtros['seccion_id'] : 0;
        $estadoPagoFiltro = (string) ($filtros['estado_pago'] ?? 'todos');

        $filas = [];
        $totalRecaudado = $recaudadoAnterioresTaller;
        $totalPagoCompleto = 0;
        $totalPagoParcial = 0;
        $totalSinRegistro = 0;
        $totalConDeuda = 0;
        $totalInscritosValidos = 0;

        foreach ($inscripciones as $ins) {
            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;
            // Ocultar trasladados, retirados y anulados de las listas activas del taller y del Jefe de Taller
            if ($mat === null || $mat['estado'] !== 'matriculado') {
                continue;
            }

            $estId = (int) $ins->estudiante_id;
            $est = $mapaEstudiantes[$estId] ?? null;
            $apo = $mapaContactos[$estId] ?? null;

            $pagosTaller = $pagosPorInscripcion->get($ins->id, collect())
                ->filter(function (PagoEstudiante $p) use ($conceptosDelTallerMapa) {
                    /** @var ConceptoPago|null $c */
                    $c = $conceptosDelTallerMapa->get($p->concepto_pago_id);

                    return $c !== null && ($c->activo || in_array($p->estado, ['pagado', 'parcial'], true));
                })
                ->sortBy(function (PagoEstudiante $p) use ($conceptosDelTallerMapa) {
                    /** @var ConceptoPago|null $c */
                    $c = $conceptosDelTallerMapa->get($p->concepto_pago_id);

                    return sprintf('%04d-%08d', $c?->orden ?? 999, $p->id);
                })
                ->values();

            $pagosFormateados = [];
            $recaudadoAlumno = 0.0;
            $pendienteAlumno = 0.0;
            $tieneParcial = false;
            $conceptosDeudaNombres = [];

            foreach ($pagosTaller as $p) {
                /** @var ConceptoPago|null $c */
                $c = $conceptosDelTallerMapa->get($p->concepto_pago_id);
                $nombreConcepto = $c?->nombre ?? 'Concepto';
                $saldoFila = $p->saldoPendiente();

                if ($p->estado === 'pagado') {
                    $recaudadoAlumno += (float) ($p->monto_pagado ?? $p->monto);
                } elseif ($p->estado === 'parcial') {
                    $abonado = (float) ($p->monto_pagado ?? 0);
                    $recaudadoAlumno += $abonado;
                    $pendienteAlumno += $saldoFila;
                    $tieneParcial = true;
                    if ($saldoFila > 0) {
                        $conceptosDeudaNombres[] = sprintf(
                            '%s (Pago parcial · Abonó: S/ %s · Falta: S/ %s)',
                            $nombreConcepto,
                            number_format($abonado, 2),
                            number_format($saldoFila, 2),
                        );
                    }
                } elseif ($p->estado === 'deuda') {
                    $pendienteAlumno += (float) $p->monto;
                    $conceptosDeudaNombres[] = $nombreConcepto;
                }

                $pagosFormateados[] = [
                    'id' => (int) $p->id,
                    'concepto_pago_id' => (int) $p->concepto_pago_id,
                    'concepto_nombre' => $nombreConcepto,
                    'monto' => (float) $p->monto,
                    'estado' => (string) $p->estado,
                    'voucher_numero' => $p->voucher_numero,
                    'voucher_fecha' => $p->voucher_fecha?->toDateString(),
                    'monto_pagado' => $p->monto_pagado !== null ? (float) $p->monto_pagado : null,
                    'saldo_pendiente' => $saldoFila,
                    'regularizado_en_anio_cerrado' => (bool) $p->regularizado_en_anio_cerrado,
                    'evidencia_drive_id' => $p->evidencia_drive_id,
                    'evidencia_nombre' => $p->evidencia_nombre,
                    'evidencia_mime' => $p->evidencia_mime,
                    'evidencia_estado' => $p->evidencia_estado,
                    'tiene_evidencia' => $p->evidencia_drive_id !== null || $p->evidencia_temp_path !== null,
                    'nota' => $p->nota,
                ];
            }

            $tieneDeuda = $pendienteAlumno > 0 || count($conceptosDeudaNombres) > 0;

            if ($recaudadoAlumno > 0 && ! $tieneDeuda) {
                $estadoCuenta = 'pago';
                $totalPagoCompleto++;
            } elseif ($recaudadoAlumno > 0 && $tieneDeuda) {
                $estadoCuenta = 'pago_parcial';
                $totalPagoParcial++;
            } else {
                $estadoCuenta = 'sin_registro';
                $totalSinRegistro++;
            }

            $totalInscritosValidos++;
            $totalRecaudado += $recaudadoAlumno;
            if ($tieneDeuda) {
                $totalConDeuda++;
            }

            $nombreCompleto = $est['nombre_completo'] ?? "Estudiante #{$estId}";
            $numDoc = (string) ($est['numero_documento'] ?? '');
            $siagie = (string) ($est['codigo_siagie'] ?? '');

            if ($buscar !== '') {
                $coincide = str_contains(mb_strtolower($nombreCompleto), $buscar)
                    || ($numDoc !== '' && str_contains(mb_strtolower($numDoc), $buscar))
                    || ($siagie !== '' && str_contains($siagie, $buscar));
                if (! $coincide) {
                    continue;
                }
            }

            if ($gradoFiltro > 0 && (int) $mat['grado_id'] !== $gradoFiltro) {
                continue;
            }
            if ($seccionFiltro > 0 && (int) $mat['seccion_id'] !== $seccionFiltro) {
                continue;
            }
            if (in_array($estadoPagoFiltro, ['pago', 'al_dia'], true) && $estadoCuenta !== 'pago') {
                continue;
            }
            if (in_array($estadoPagoFiltro, ['pago_parcial', 'parcial'], true) && $estadoCuenta !== 'pago_parcial') {
                continue;
            }
            if ($estadoPagoFiltro === 'sin_registro' && $estadoCuenta !== 'sin_registro') {
                continue;
            }
            if ($estadoPagoFiltro === 'con_deuda' && ! $tieneDeuda) {
                continue;
            }

            $cambiosIns = $cambiosPorInscripcion->get($ins->id, collect())
                ->map(function (CambioTaller $cb) use ($mapaTalleres, $mapaSeccionesCambios) {
                    $tOrig = $mapaTalleres[(int) $cb->taller_origen_id] ?? null;
                    $tDest = $mapaTalleres[(int) $cb->taller_destino_id] ?? null;
                    $sOrig = $cb->seccion_origen_id ? ($mapaSeccionesCambios[(int) $cb->seccion_origen_id] ?? null) : null;
                    $sDest = $cb->seccion_destino_id ? ($mapaSeccionesCambios[(int) $cb->seccion_destino_id] ?? null) : null;

                    return [
                        'id' => (int) $cb->id,
                        'taller_origen' => $tOrig['nombre'] ?? "#{$cb->taller_origen_id}",
                        'taller_destino' => $tDest['nombre'] ?? "#{$cb->taller_destino_id}",
                        'seccion_origen' => $sOrig ? "{$sOrig['grado']} {$sOrig['letra']}" : null,
                        'seccion_destino' => $sDest ? "{$sDest['grado']} {$sDest['letra']}" : null,
                        'fecha_cambio' => $cb->fecha_cambio?->toDateString(),
                        'motivo' => (string) $cb->motivo,
                        'transferencia_cuota' => false,
                    ];
                })
                ->values()
                ->all();

            $filas[] = [
                'inscripcion_id' => (int) $ins->id,
                'matricula_id' => (int) $ins->matricula_id,
                'estudiante_id' => $estId,
                'origen' => (string) $ins->origen,
                'fecha_asignacion' => $ins->fecha_asignacion?->toDateString(),
                'nombre_completo' => $nombreCompleto,
                'tipo_documento' => $est['tipo_documento'] ?? null,
                'numero_documento' => $est['numero_documento'] ?? null,
                'codigo_siagie' => $est['codigo_siagie'] ?? null,
                'seccion_id' => (int) $mat['seccion_id'],
                'grado_id' => (int) $mat['grado_id'],
                'grado_numero' => (int) $mat['grado_numero'],
                'grado' => (string) $mat['grado'],
                'seccion' => (string) $mat['seccion'],
                'estado_matricula' => 'matriculado',
                'apoderado_id' => $apo['apoderado_id'] ?? null,
                'apoderado_nombre' => $apo['apoderado'] ?? null,
                'apoderado_telefono' => $apo['telefono'] ?? null,
                'estado_cuenta' => $estadoCuenta,
                'tiene_deuda' => $tieneDeuda,
                'tiene_parcial' => $tieneParcial || $estadoCuenta === 'pago_parcial',
                'monto_pagado_total' => round($recaudadoAlumno, 2),
                'monto_pendiente_total' => round($pendienteAlumno, 2),
                'conceptos_adeudados' => $conceptosDeudaNombres,
                'pagos' => $pagosFormateados,
                'cambios' => $cambiosIns,
                'comunicaciones_count' => (int) ($comunicacionesConteo->get($estId) ?? 0),
            ];
        }

        $filasOrdenadas = collect($filas)
            ->sortBy(fn (array $f) => sprintf(
                '%02d-%s-%s',
                $f['grado_numero'],
                $f['seccion'],
                mb_strtolower($f['nombre_completo']),
            ))
            ->values()
            ->all();

        return [
            'taller' => $tallerInfo,
            'grados' => $grados,
            'modulos_formativos' => $modulos,
            'conceptos' => $conceptos,
            'inscripciones' => $filasOrdenadas,
            'metricas' => [
                'inscritos' => $totalInscritosValidos,
                'con_pago' => $totalPagoCompleto + $totalPagoParcial,
                'pago_completo' => $totalPagoCompleto,
                'pago_parcial' => $totalPagoParcial,
                'sin_registro' => $totalSinRegistro,
                'al_dia' => $totalPagoCompleto,
                'con_deuda' => $totalConDeuda,
                'monto_recaudado' => round($totalRecaudado, 2),
                'recaudado_anios_anteriores' => round($recaudadoAnterioresTaller, 2),
            ],
        ];
    }

    /**
     * Datos para la seccion dedicada de Cambios de Taller:
     * solo incluye estudiantes activos ('matriculado') con taller asignado para el buscador en vivo.
     *
     * @return array{inscritos: list<array<string, mixed>>, cambios: list<array<string, mixed>>}
     */
    public function datosCambiosDelAnio(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return ['inscritos' => [], 'cambios' => []];
        }

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->whereNotNull('taller_id')
            ->get();

        if ($inscripciones->isEmpty()) {
            return ['inscritos' => [], 'cambios' => []];
        }

        $inscripcionIds = $inscripciones->pluck('id')->map(fn ($id) => (int) $id)->all();
        $estudianteIds = $inscripciones->pluck('estudiante_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $matriculaIds = $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);
        $mapaMatriculas = $this->estudiantesLookup->matriculasPorIds($matriculaIds);
        $mapaTalleres = $this->talleresCatalogo->talleresPorIds(
            $inscripciones->pluck('taller_id')->map(fn ($id) => (int) $id)->unique()->values()->all()
        );

        $pagosResumen = PagoEstudiante::query()
            ->where('es_pago_anio_anterior', false)
            ->whereIn('inscripcion_id', $inscripcionIds)
            ->get()
            ->groupBy('inscripcion_id');

        $inscritos = [];
        $insPorId = [];

        foreach ($inscripciones as $ins) {
            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;
            if ($mat === null || $mat['estado'] === 'anulada') {
                continue;
            }

            $estId = (int) $ins->estudiante_id;
            $est = $mapaEstudiantes[$estId] ?? null;
            $taller = $mapaTalleres[(int) $ins->taller_id] ?? ['id' => (int) $ins->taller_id, 'codigo' => 'TALL', 'nombre' => 'Taller'];

            $pagosIns = $pagosResumen->get($ins->id, collect());
            $pagado = 0.0;
            $pendiente = 0.0;
            foreach ($pagosIns as $p) {
                if ($p->estado === 'pagado') {
                    $pagado += (float) ($p->monto_pagado ?? $p->monto);
                } elseif ($p->estado === 'parcial') {
                    $pagado += (float) ($p->monto_pagado ?? 0);
                    $pendiente += $p->saldoPendiente();
                } elseif ($p->estado === 'deuda') {
                    $pendiente += (float) $p->monto;
                }
            }

            $estadoCuenta = $pagado > 0 ? ($pendiente > 0 ? 'pago_parcial' : 'pago') : 'sin_registro';

            $fila = [
                'inscripcion_id' => (int) $ins->id,
                'estudiante_id' => $estId,
                'nombre_completo' => $est['nombre_completo'] ?? "Estudiante #{$estId}",
                'tipo_documento' => $est['tipo_documento'] ?? null,
                'numero_documento' => $est['numero_documento'] ?? null,
                'codigo_siagie' => $est['codigo_siagie'] ?? null,
                'grado_id' => (int) $mat['grado_id'],
                'grado_numero' => (int) $mat['grado_numero'],
                'grado' => (string) $mat['grado'],
                'seccion_id' => (int) $mat['seccion_id'],
                'seccion' => (string) $mat['seccion'],
                'estado_matricula' => (string) $mat['estado'],
                'taller_id' => (int) $taller['id'],
                'taller_codigo' => (string) $taller['codigo'],
                'taller_nombre' => (string) $taller['nombre'],
                'estado_cuenta' => $estadoCuenta,
                'tiene_deuda' => $pendiente > 0,
                'monto_pendiente_total' => round($pendiente, 2),
            ];

            $insPorId[(int) $ins->id] = $fila;
            if ($mat['estado'] === 'matriculado') {
                $inscritos[] = $fila;
            }
        }

        $inscritosOrdenados = collect($inscritos)
            ->sortBy(fn (array $f) => sprintf('%02d-%s-%s', $f['grado_numero'], $f['seccion'], mb_strtolower($f['nombre_completo'])))
            ->values()
            ->all();

        $cambiosModelos = CambioTaller::query()
            ->whereIn('inscripcion_id', $inscripcionIds)
            ->orderByDesc('id')
            ->get();

        $talleresCambiosIds = $cambiosModelos
            ->flatMap(fn (CambioTaller $c) => [(int) $c->taller_origen_id, (int) $c->taller_destino_id])
            ->unique()->values()->all();
        $mapaTalleresCambios = $this->talleresCatalogo->talleresPorIds($talleresCambiosIds);

        $seccionesCambiosIds = $cambiosModelos
            ->flatMap(fn (CambioTaller $c) => array_filter([(int) $c->seccion_origen_id, (int) $c->seccion_destino_id]))
            ->unique()->values()->all();
        $mapaSeccionesCambios = $this->anioEscolarService->seccionesPorIds($seccionesCambiosIds);

        $cambios = $cambiosModelos->map(function (CambioTaller $cb) use ($insPorId, $mapaTalleresCambios, $mapaSeccionesCambios) {
            $estInfo = $insPorId[(int) $cb->inscripcion_id] ?? null;
            $tOrig = $mapaTalleresCambios[(int) $cb->taller_origen_id] ?? null;
            $tDest = $mapaTalleresCambios[(int) $cb->taller_destino_id] ?? null;
            $sOrig = $cb->seccion_origen_id ? ($mapaSeccionesCambios[(int) $cb->seccion_origen_id] ?? null) : null;
            $sDest = $cb->seccion_destino_id ? ($mapaSeccionesCambios[(int) $cb->seccion_destino_id] ?? null) : null;

            return [
                'id' => (int) $cb->id,
                'estudiante_id' => $estInfo['estudiante_id'] ?? 0,
                'nombre_completo' => $estInfo['nombre_completo'] ?? 'Estudiante',
                'numero_documento' => $estInfo['numero_documento'] ?? null,
                'taller_origen' => $tOrig['nombre'] ?? "#{$cb->taller_origen_id}",
                'taller_destino' => $tDest['nombre'] ?? "#{$cb->taller_destino_id}",
                'seccion_origen' => $sOrig ? "{$sOrig['grado']} {$sOrig['letra']}" : null,
                'seccion_destino' => $sDest ? "{$sDest['grado']} {$sDest['letra']}" : null,
                'fecha_cambio' => $cb->fecha_cambio?->toDateString(),
                'motivo' => (string) $cb->motivo,
                'transferencia_cuota' => false,
            ];
        })->values()->all();

        return [
            'inscritos' => $inscritosOrdenados,
            'cambios' => $cambios,
        ];
    }

    /**
     * Directorio ligero de estudiantes (incluyendo historico y trasladados/retirados) para
     * el buscador con sugerencias en vivo de Subdireccion que abre directamente la ficha historica.
     *
     * @return list<array<string, mixed>>
     */
    public function directorioBuscadorHistorial(Authorizable&Authenticatable $usuario, int $anioEscolarId): array
    {
        if (! $usuario->can('talleres.ficha_deudas')) {
            return [];
        }

        $query = InscripcionTaller::query()->orderByDesc('anio_escolar_id')->orderByDesc('id');

        if (! $usuario->can('talleres.ver_todos')) {
            $visibles = $this->accesoTalleres->talleresVisibles($usuario, $anioEscolarId);
            $idsVisibles = array_map(fn (array $t) => (int) $t['id'], $visibles);
            if ($idsVisibles === []) {
                return [];
            }
            $query->whereIn('taller_id', $idsVisibles);
        }

        $inscripciones = $query->get();

        $ultimaPorEstudiante = [];
        $inscripcionesIdsPorEstudiante = [];

        foreach ($inscripciones as $ins) {
            $estId = (int) $ins->estudiante_id;
            $inscripcionesIdsPorEstudiante[$estId][] = (int) $ins->id;
            if (! isset($ultimaPorEstudiante[$estId])) {
                $ultimaPorEstudiante[$estId] = $ins;
            }
        }

        $matriculasSinTaller = [];
        if ($usuario->can('talleres.ver_todos') && $anioEscolarId > 0) {
            foreach ($this->estudiantesLookup->matriculasNoAnuladasDelAnio($anioEscolarId) as $matAnio) {
                $estId = (int) $matAnio['estudiante_id'];
                if (! isset($ultimaPorEstudiante[$estId]) && ! isset($matriculasSinTaller[$estId])) {
                    $matriculasSinTaller[$estId] = $matAnio;
                }
            }
        }

        if ($ultimaPorEstudiante === [] && $matriculasSinTaller === []) {
            return [];
        }

        $estudianteIds = array_values(array_unique(array_merge(
            array_keys($ultimaPorEstudiante),
            array_keys($matriculasSinTaller),
        )));
        $matriculaIds = array_values(array_unique(array_map(
            fn (InscripcionTaller $ins) => (int) $ins->matricula_id,
            $ultimaPorEstudiante,
        )));
        $tallerIds = array_values(array_unique(array_filter(array_map(
            fn (InscripcionTaller $ins) => $ins->taller_id !== null ? (int) $ins->taller_id : 0,
            $ultimaPorEstudiante,
        ), fn (int $id) => $id > 0)));

        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);
        $mapaContactos = $this->estudiantesLookup->contactosApoderados($estudianteIds);
        $mapaMatriculas = $matriculaIds !== [] ? $this->estudiantesLookup->matriculasPorIds($matriculaIds) : [];
        $mapaTalleres = $tallerIds !== [] ? $this->talleresCatalogo->talleresPorIds($tallerIds) : [];
        $mapaAnios = collect($this->anioEscolarService->listarAnios())->keyBy('id');

        $deudasPorInscripcion = $inscripciones->isEmpty()
            ? collect()
            : PagoEstudiante::query()
                ->where('es_pago_anio_anterior', false)
                ->whereIn('inscripcion_id', $inscripciones->pluck('id')->all())
                ->whereIn('estado', ['deuda', 'parcial'])
                ->selectRaw("inscripcion_id, SUM(CASE WHEN estado = 'parcial' THEN GREATEST(0, monto - COALESCE(monto_pagado, 0)) ELSE monto END) as total")
                ->groupBy('inscripcion_id')
                ->pluck('total', 'inscripcion_id');

        $resultado = [];
        foreach ($ultimaPorEstudiante as $estId => $ins) {
            $est = $mapaEstudiantes[$estId] ?? null;
            if ($est === null) {
                continue;
            }

            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;
            $taller = $ins->taller_id !== null
                ? ($mapaTalleres[(int) $ins->taller_id] ?? ['codigo' => 'TALL', 'nombre' => 'Taller'])
                : ['codigo' => 'SIN', 'nombre' => 'Sin taller registrado'];
            $contacto = $mapaContactos[$estId] ?? ['apoderado' => null, 'telefono' => null];
            $anioRow = $mapaAnios->get((int) $ins->anio_escolar_id);

            $deudaTotal = 0.0;
            foreach ($inscripcionesIdsPorEstudiante[$estId] ?? [] as $insId) {
                $deudaTotal += (float) ($deudasPorInscripcion->get($insId) ?? 0);
            }

            $resultado[] = [
                'estudiante_id' => $estId,
                'nombre_completo' => (string) $est['nombre_completo'],
                'tipo_documento' => $est['tipo_documento'] ?? null,
                'numero_documento' => $est['numero_documento'] ?? null,
                'codigo_siagie' => $est['codigo_siagie'] ?? null,
                'grado' => (string) ($mat['grado'] ?? '—'),
                'seccion' => (string) ($mat['seccion'] ?? ''),
                'taller_codigo' => (string) $taller['codigo'],
                'taller_nombre' => (string) $taller['nombre'],
                'ultimo_anio' => (int) ($anioRow['anio'] ?? 0),
                'apoderado_nombre' => $contacto['apoderado'] ?? null,
                'apoderado_telefono' => $contacto['telefono'] ?? null,
                'deuda_historica' => round($deudaTotal, 2),
            ];
        }

        $anioActualNum = (int) ($mapaAnios->get($anioEscolarId)['anio'] ?? 0);
        foreach ($matriculasSinTaller as $estId => $matAnio) {
            $est = $mapaEstudiantes[$estId] ?? null;
            if ($est === null) {
                continue;
            }
            $contacto = $mapaContactos[$estId] ?? ['apoderado' => null, 'telefono' => null];

            $resultado[] = [
                'estudiante_id' => $estId,
                'nombre_completo' => (string) $est['nombre_completo'],
                'tipo_documento' => $est['tipo_documento'] ?? null,
                'numero_documento' => $est['numero_documento'] ?? null,
                'codigo_siagie' => $est['codigo_siagie'] ?? null,
                'grado' => (string) ($matAnio['grado'] ?? '—'),
                'seccion' => (string) ($matAnio['seccion'] ?? ''),
                'taller_codigo' => 'SIN',
                'taller_nombre' => 'Sin taller asignado',
                'ultimo_anio' => $anioActualNum,
                'apoderado_nombre' => $contacto['apoderado'] ?? null,
                'apoderado_telefono' => $contacto['telefono'] ?? null,
                'deuda_historica' => 0.0,
            ];
        }

        usort($resultado, fn (array $a, array $b) => strcmp(
            mb_strtolower($a['nombre_completo']),
            mb_strtolower($b['nombre_completo']),
        ));

        return $resultado;
    }
}

<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;

final class ReportesDeudasTalleresService
{
    public function __construct(
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
    ) {}

    /**
     * Lista global de estudiantes activos ('matriculado') en estado 'Sin registro' o 'Pago parcial'
     * filtrable por taller, grado, seccion y busqueda (excluyendo trasladados y retirados).
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function listaDeudores(Authorizable&Authenticatable $usuario, int $anioEscolarId, array $filtros = []): array
    {
        $anio = $this->anioEscolarService->obtener($anioEscolarId)
            ?? $this->anioEscolarService->anioActivo();
        $anioId = (int) ($anio['id'] ?? 0);

        $visibles = $this->accesoTalleres->talleresVisibles($usuario, $anioId);
        $idsVisibles = array_map(fn (array $t) => (int) $t['id'], $visibles);
        $mapaTalleres = collect($visibles)->keyBy('id');

        $tallerFiltro = isset($filtros['taller_id']) && is_numeric($filtros['taller_id']) ? (int) $filtros['taller_id'] : 0;
        $gradoFiltro = isset($filtros['grado_id']) && is_numeric($filtros['grado_id']) ? (int) $filtros['grado_id'] : 0;
        $seccionFiltro = isset($filtros['seccion_id']) && is_numeric($filtros['seccion_id']) ? (int) $filtros['seccion_id'] : 0;
        $buscar = mb_strtolower(trim((string) ($filtros['buscar'] ?? '')));

        if ($anioId <= 0 || $idsVisibles === []) {
            return [
                'anio' => $anio,
                'filtro_etiqueta' => 'Sin registros disponibles',
                'totales' => [
                    'deudores' => 0,
                    'sin_registro' => 0,
                    'pago_parcial' => 0,
                    'conceptos_adeudados' => 0,
                    'monto_pendiente' => 0.0,
                ],
                'deudores' => [],
            ];
        }

        $tallerIdsConsulta = $tallerFiltro > 0
            ? (in_array($tallerFiltro, $idsVisibles, true) ? [$tallerFiltro] : [])
            : $idsVisibles;

        $inscripciones = $tallerIdsConsulta === []
            ? collect()
            : InscripcionTaller::query()
                ->where('anio_escolar_id', $anioId)
                ->whereIn('taller_id', $tallerIdsConsulta)
                ->get();

        $conceptosActivos = $tallerIdsConsulta === []
            ? collect()
            : ConceptoPago::query()
                ->where('anio_escolar_id', $anioId)
                ->whereIn('taller_id', $tallerIdsConsulta)
                ->where('activo', true)
                ->orderBy('orden')
                ->orderBy('id')
                ->get()
                ->keyBy('id');

        $todosPagosPorInscripcion = ($inscripciones->isEmpty() || $conceptosActivos->isEmpty())
            ? collect()
            : PagoEstudiante::query()
                ->where('es_pago_anio_anterior', false)
                ->whereIn('inscripcion_id', $inscripciones->pluck('id')->all())
                ->whereIn('concepto_pago_id', $conceptosActivos->keys()->all())
                ->get()
                ->groupBy('inscripcion_id');

        $estudianteIds = $inscripciones->pluck('estudiante_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        // Cuotas individuales de años anteriores (registradas en este año, con el taller de ESE año)
        $anterioresPorEstudiante = $estudianteIds === []
            ? collect()
            : PagoEstudiante::query()
                ->where('es_pago_anio_anterior', true)
                ->where('anio_recaudacion_id', $anioId)
                ->whereIn('estudiante_id', $estudianteIds)
                ->whereIn('estado', ['deuda', 'parcial', 'pagado'])
                ->orderBy('anio_correspondiente')
                ->orderBy('id')
                ->get()
                ->groupBy('estudiante_id');
        $nombresTalleresAnteriores = $anterioresPorEstudiante->isEmpty()
            ? []
            : $this->talleresCatalogo->talleresPorIds(
                $anterioresPorEstudiante->flatten()->pluck('taller_correspondiente_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()
            );
        $matriculaIds = $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->unique()->values()->all();

        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);
        $mapaMatriculas = $this->estudiantesLookup->matriculasPorIds($matriculaIds);
        $mapaContactos = $this->estudiantesLookup->contactosApoderados($estudianteIds);

        $comunicacionesConteo = $estudianteIds === []
            ? collect()
            : ComunicacionApoderado::query()
                ->where('anio_escolar_id', $anioId)
                ->whereIn('estudiante_id', $estudianteIds)
                ->selectRaw('estudiante_id, count(*) as total')
                ->groupBy('estudiante_id')
                ->pluck('total', 'estudiante_id');

        $deudores = [];
        $totalConceptosAdeudados = 0;
        $totalSinRegistro = 0;
        $totalPagoParcial = 0;
        $montoTotalPendiente = 0.0;

        foreach ($inscripciones as $ins) {
            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;
            // Ocultar trasladados y retirados de las listas activas de deudores
            if ($mat === null || $mat['estado'] !== 'matriculado') {
                continue;
            }

            $pagosTallerIns = $todosPagosPorInscripcion->get($ins->id, collect())
                ->filter(function (PagoEstudiante $p) use ($conceptosActivos, $ins) {
                    /** @var ConceptoPago|null $c */
                    $c = $conceptosActivos->get($p->concepto_pago_id);

                    return $c !== null && (int) $c->taller_id === (int) $ins->taller_id;
                });

            $anterioresIns = $anterioresPorEstudiante->get((int) $ins->estudiante_id, collect());
            $pagosTallerIns = $pagosTallerIns->concat($anterioresIns);

            // Primero las cuotas de años anteriores (más antiguas), luego las del año en orden de concepto
            $deudasIns = $pagosTallerIns
                ->filter(fn (PagoEstudiante $p) => in_array($p->estado, ['deuda', 'parcial'], true))
                ->sortBy(function (PagoEstudiante $p) use ($conceptosActivos) {
                    if ($p->es_pago_anio_anterior) {
                        return sprintf('0-%04d-%08d', (int) $p->anio_correspondiente, $p->id);
                    }
                    /** @var ConceptoPago|null $c */
                    $c = $conceptosActivos->get($p->concepto_pago_id);

                    return sprintf('1-%04d-%08d', $c?->orden ?? 999, $p->id);
                })
                ->values();

            if ($deudasIns->isEmpty()) {
                continue;
            }

            if ($gradoFiltro > 0 && (int) $mat['grado_id'] !== $gradoFiltro) {
                continue;
            }
            if ($seccionFiltro > 0 && (int) $mat['seccion_id'] !== $seccionFiltro) {
                continue;
            }

            $estId = (int) $ins->estudiante_id;
            $est = $mapaEstudiantes[$estId] ?? null;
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

            $tallerInfo = $mapaTalleres->get((int) $ins->taller_id) ?? [
                'id' => (int) $ins->taller_id,
                'codigo' => 'TALL',
                'nombre' => 'Taller',
            ];
            $apo = $mapaContactos[$estId] ?? null;

            $abonadoTotalAlumno = 0.0;
            foreach ($pagosTallerIns as $pt) {
                if (in_array($pt->estado, ['pagado', 'parcial'], true)) {
                    $abonadoTotalAlumno += (float) ($pt->monto_pagado ?? ($pt->estado === 'pagado' ? $pt->monto : 0));
                }
            }

            $detalleConceptos = [];
            $pendienteEstudiante = 0.0;

            foreach ($deudasIns as $p) {
                /** @var ConceptoPago|null $c */
                $c = $conceptosActivos->get($p->concepto_pago_id);
                $montoBase = round((float) $p->monto, 2);
                $montoPagado = $p->estado === 'parcial' && $p->monto_pagado !== null
                    ? round((float) $p->monto_pagado, 2)
                    : 0.0;
                $saldoFila = $p->saldoPendiente();

                if ($saldoFila <= 0) {
                    continue;
                }

                $pendienteEstudiante += $saldoFila;

                $nombreConcepto = $c?->nombre ?? 'Concepto';
                if ($p->es_pago_anio_anterior) {
                    $tallerAnterior = $nombresTalleresAnteriores[(int) $p->taller_correspondiente_id]['nombre'] ?? null;
                    $nombreConcepto = (string) $p->concepto_libre_nombre.($tallerAnterior ? " ({$tallerAnterior})" : '');
                }

                $detalleConceptos[] = [
                    'pago_id' => (int) $p->id,
                    'concepto_id' => (int) ($p->concepto_pago_id ?? 0),
                    'nombre' => $nombreConcepto,
                    'estado' => (string) $p->estado,
                    'monto' => $montoBase,
                    'monto_pagado' => $montoPagado,
                    'saldo_pendiente' => $saldoFila,
                ];
            }

            if ($detalleConceptos === []) {
                continue;
            }

            $estadoCuenta = $abonadoTotalAlumno > 0 ? 'pago_parcial' : 'sin_registro';
            if ($estadoCuenta === 'pago_parcial') {
                $totalPagoParcial++;
            } else {
                $totalSinRegistro++;
            }

            $totalConceptosAdeudados += count($detalleConceptos);
            $montoTotalPendiente += $pendienteEstudiante;

            $deudores[] = [
                'inscripcion_id' => (int) $ins->id,
                'estudiante_id' => $estId,
                'nombre_completo' => $nombreCompleto,
                'tipo_documento' => $est['tipo_documento'] ?? null,
                'numero_documento' => $est['numero_documento'] ?? null,
                'codigo_siagie' => $est['codigo_siagie'] ?? null,
                'grado_id' => (int) $mat['grado_id'],
                'grado_numero' => (int) $mat['grado_numero'],
                'grado' => (string) $mat['grado'],
                'seccion_id' => (int) $mat['seccion_id'],
                'seccion' => (string) $mat['seccion'],
                'estado_matricula' => 'matriculado',
                'estado_cuenta' => $estadoCuenta,
                'taller_id' => (int) $tallerInfo['id'],
                'taller_codigo' => (string) $tallerInfo['codigo'],
                'taller_nombre' => (string) $tallerInfo['nombre'],
                'conceptos_adeudados' => $detalleConceptos,
                'conceptos_resumen' => implode(', ', array_map(
                    fn (array $item) => $item['estado'] === 'parcial'
                        ? sprintf(
                            '%s (Pago parcial · Abonó: S/ %s · Falta: S/ %s)',
                            $item['nombre'],
                            number_format($item['monto_pagado'], 2),
                            number_format($item['saldo_pendiente'], 2),
                        )
                        : sprintf('%s (Sin registro · S/ %s)', $item['nombre'], number_format($item['saldo_pendiente'], 2)),
                    $detalleConceptos,
                )),
                'monto_pendiente' => round($pendienteEstudiante, 2),
                'apoderado_id' => $apo['apoderado_id'] ?? null,
                'apoderado_nombre' => $apo['apoderado'] ?? null,
                'apoderado_telefono' => $apo['telefono'] ?? null,
                'comunicaciones_count' => (int) ($comunicacionesConteo->get($estId) ?? 0),
            ];
        }

        $deudoresOrdenados = collect($deudores)
            ->sortBy(fn (array $d) => sprintf(
                '%s-%02d-%s-%s',
                mb_strtolower($d['taller_nombre']),
                $d['grado_numero'],
                $d['seccion'],
                mb_strtolower($d['nombre_completo']),
            ))
            ->values()
            ->all();

        $partesFiltro = [];
        if ($tallerFiltro > 0 && $mapaTalleres->has($tallerFiltro)) {
            $partesFiltro[] = 'Taller: '.$mapaTalleres->get($tallerFiltro)['nombre'];
        } else {
            $partesFiltro[] = 'Todos los talleres';
        }
        if ($seccionFiltro > 0) {
            $secInfo = $this->anioEscolarService->seccionesPorIds([$seccionFiltro])[$seccionFiltro] ?? null;
            if ($secInfo) {
                $partesFiltro[] = "Sección: {$secInfo['grado']} {$secInfo['letra']}";
            }
        } elseif ($gradoFiltro > 0) {
            $gradoNombre = collect($this->anioEscolarService->gradosActivos())->firstWhere('id', $gradoFiltro)['nombre'] ?? "Grado #{$gradoFiltro}";
            $partesFiltro[] = "Grado: {$gradoNombre}";
        }

        return [
            'anio' => $anio,
            'filtro_etiqueta' => implode(' · ', $partesFiltro),
            'totales' => [
                'deudores' => count($deudoresOrdenados),
                'sin_registro' => $totalSinRegistro,
                'pago_parcial' => $totalPagoParcial,
                'conceptos_adeudados' => $totalConceptosAdeudados,
                'monto_pendiente' => round($montoTotalPendiente, 2),
            ],
            'deudores' => $deudoresOrdenados,
        ];
    }

    /**
     * Construye la Ficha Individual Historica del estudiante (consolidando inscripciones anuales
     * y pagos puntuales de anios anteriores).
     *
     * @return array<string, mixed>
     */
    public function fichaHistoricaEstudiante(int $estudianteId): array
    {
        $estudiantes = $this->estudiantesLookup->estudiantes([$estudianteId]);
        $estudiante = $estudiantes[$estudianteId] ?? null;

        if ($estudiante === null) {
            abort(404, 'El estudiante solicitado no existe.');
        }

        $apoderado = $this->estudiantesLookup->contactoApoderado($estudianteId);

        $inscripciones = InscripcionTaller::query()
            ->with(['pagos.concepto', 'pagos.devoluciones', 'cambios'])
            ->where('estudiante_id', $estudianteId)
            ->get();

        $pagosAniosAnteriores = PagoEstudiante::query()
            ->with('devoluciones')
            ->where('es_pago_anio_anterior', true)
            ->where('estudiante_id', $estudianteId)
            ->orderByDesc('anio_correspondiente')
            ->orderByDesc('id')
            ->get();

        $mapaAnios = collect($this->anioEscolarService->listarAnios())->keyBy('id');
        $mapaGrados = collect($this->anioEscolarService->gradosActivos())->keyBy('id');
        $mapaMatriculas = $this->estudiantesLookup->matriculasPorIds(
            $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all()
        );

        $tallerIdsFromIns = $inscripciones->flatMap(function (InscripcionTaller $ins) {
            $ids = $ins->taller_id !== null ? [(int) $ins->taller_id] : [];
            foreach ($ins->pagos as $p) {
                if ($p->concepto) {
                    $ids[] = (int) $p->concepto->taller_id;
                }
            }
            foreach ($ins->cambios as $cb) {
                $ids[] = (int) $cb->taller_origen_id;
                $ids[] = (int) $cb->taller_destino_id;
            }

            return $ids;
        })->all();

        $tallerIdsFromHist = $pagosAniosAnteriores
            ->pluck('taller_correspondiente_id')
            ->filter(fn ($id) => $id !== null && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->all();

        $tallerIds = array_values(array_unique(array_merge($tallerIdsFromIns, $tallerIdsFromHist)));
        $mapaTalleres = $tallerIds !== [] ? $this->talleresCatalogo->talleresPorIds($tallerIds) : [];

        $totalHistoricoPagado = 0.0;
        $totalHistoricoDeuda = 0.0;

        $periodosPorAnio = [];

        foreach ($inscripciones as $ins) {
            $anioInfo = $mapaAnios->get((int) $ins->anio_escolar_id) ?? [
                'id' => (int) $ins->anio_escolar_id,
                'anio' => 0,
                'estado' => 'cerrado',
            ];
            $anioNum = (int) $anioInfo['anio'];
            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;
            $tallerActual = $ins->taller_id !== null
                ? ($mapaTalleres[(int) $ins->taller_id] ?? ['id' => (int) $ins->taller_id, 'codigo' => 'TALL', 'nombre' => 'Taller'])
                : ['id' => 0, 'codigo' => 'SIN', 'nombre' => 'Sin taller registrado'];

            $pagosOrdenados = $ins->pagos
                ->filter(function (PagoEstudiante $p) use ($ins) {
                    if ($p->es_pago_anio_anterior) {
                        return false;
                    }
                    $c = $p->concepto;
                    if ($c === null) {
                        return false;
                    }
                    if ($ins->taller_id !== null && (int) $c->taller_id === (int) $ins->taller_id) {
                        return $c->activo || in_array($p->estado, ['pagado', 'parcial'], true);
                    }

                    return $p->estado !== 'deuda';
                })
                ->sortBy(fn (PagoEstudiante $p) => sprintf('%04d-%08d', $p->concepto?->orden ?? 999, $p->id))
                ->values();

            $pagadoAnio = 0.0;
            $deudaAnio = 0.0;
            $detallePagos = [];

            foreach ($pagosOrdenados as $p) {
                $c = $p->concepto;
                $tConcepto = $c ? ($mapaTalleres[(int) $c->taller_id] ?? null) : null;
                $saldoFila = $p->saldoPendiente();

                if ($p->estado === 'pagado') {
                    $montoPag = (float) ($p->monto_pagado ?? $p->monto);
                    $pagadoAnio += $montoPag;
                    $totalHistoricoPagado += $montoPag;
                } elseif ($p->estado === 'parcial') {
                    $montoPag = (float) ($p->monto_pagado ?? 0);
                    $pagadoAnio += $montoPag;
                    $totalHistoricoPagado += $montoPag;
                    if ($c && $ins->taller_id !== null && (int) $c->taller_id === (int) $ins->taller_id) {
                        $deudaAnio += $saldoFila;
                        $totalHistoricoDeuda += $saldoFila;
                    }
                } elseif ($p->estado === 'deuda' && $c && $ins->taller_id !== null && (int) $c->taller_id === (int) $ins->taller_id) {
                    $montoDeuda = (float) $p->monto;
                    $deudaAnio += $montoDeuda;
                    $totalHistoricoDeuda += $montoDeuda;
                }

                $detallePagos[] = [
                    'id' => (int) $p->id,
                    'concepto' => $c?->nombre ?? 'Concepto',
                    'taller_concepto' => $tConcepto['nombre'] ?? $tallerActual['nombre'],
                    'monto' => (float) $p->monto,
                    'estado' => (string) $p->estado,
                    'voucher_numero' => $p->voucher_numero,
                    'voucher_fecha' => $p->voucher_fecha?->toDateString(),
                    'monto_pagado' => $p->monto_pagado !== null ? (float) $p->monto_pagado : null,
                    'saldo_pendiente' => $saldoFila,
                    'regularizado_en_anio_cerrado' => (bool) $p->regularizado_en_anio_cerrado,
                    'es_pago_anio_anterior' => false,
                    'anio_recaudacion' => null,
                    'tiene_evidencia' => $p->evidencia_drive_id !== null || $p->evidencia_temp_path !== null,
                    'evidencia_estado' => $p->evidencia_estado,
                    'nota' => $p->nota,
                    'devoluciones' => $p->devoluciones->map(fn ($d) => [
                        'id' => (int) $d->id,
                        'monto' => (float) $d->monto,
                        'fecha' => $d->fecha?->toDateString(),
                        'motivo' => (string) $d->motivo,
                        'sigue_debiendo' => (bool) $d->sigue_debiendo,
                        'tiene_constancia' => $d->constancia_ubicacion !== null,
                    ])->values()->all(),
                ];
            }

            $cambios = $ins->cambios->map(function (CambioTaller $cb) use ($mapaTalleres) {
                $orig = $mapaTalleres[(int) $cb->taller_origen_id]['nombre'] ?? "#{$cb->taller_origen_id}";
                $dest = $mapaTalleres[(int) $cb->taller_destino_id]['nombre'] ?? "#{$cb->taller_destino_id}";

                return [
                    'fecha_cambio' => $cb->fecha_cambio?->toDateString(),
                    'origen' => $orig,
                    'destino' => $dest,
                    'motivo' => (string) $cb->motivo,
                    'transferencia_cuota' => false,
                ];
            })->values()->all();

            $periodosPorAnio[$anioNum] = [
                'anio' => $anioNum,
                'estado_anio' => (string) $anioInfo['estado'],
                'grado' => (string) ($mat['grado'] ?? ''),
                'seccion' => (string) ($mat['seccion'] ?? ''),
                'estado_matricula' => (string) ($mat['estado'] ?? ''),
                'taller_codigo' => (string) $tallerActual['codigo'],
                'taller_nombre' => (string) $tallerActual['nombre'],
                'origen_asignacion' => (string) $ins->origen,
                'pagado_anio' => round($pagadoAnio, 2),
                'deuda_anio' => round($deudaAnio, 2),
                'pagos' => $detallePagos,
                'cambios' => $cambios,
            ];
        }

        // Integrar pagos puntuales de anios anteriores en su anio correspondiente
        foreach ($pagosAniosAnteriores as $pa) {
            $anioCorr = (int) ($pa->anio_correspondiente ?? 0);
            $anioRecInfo = $pa->anio_recaudacion_id !== null ? $mapaAnios->get((int) $pa->anio_recaudacion_id) : null;
            $anioRecNum = $anioRecInfo !== null ? (int) $anioRecInfo['anio'] : null;
            $gradoInfo = $pa->grado_correspondiente_id !== null ? $mapaGrados->get((int) $pa->grado_correspondiente_id) : null;
            $gradoNombre = (string) ($gradoInfo['nombre'] ?? '—');
            $tallerHist = $pa->taller_correspondiente_id !== null
                ? ($mapaTalleres[(int) $pa->taller_correspondiente_id] ?? null)
                : null;

            $montoPag = $pa->estado === 'anulado' ? 0.0 : ($pa->monto_pagado !== null ? (float) $pa->monto_pagado : ($pa->estado === 'pagado' ? (float) $pa->monto : 0.0));
            $saldoAnterior = $pa->saldoPendiente();
            $totalHistoricoPagado += $montoPag;
            $totalHistoricoDeuda += $saldoAnterior;

            $itemPago = [
                'id' => (int) $pa->id,
                'concepto' => (string) ($pa->concepto_libre_nombre ?? 'Cuota de Taller'),
                'taller_concepto' => $tallerHist['nombre'] ?? 'Sin taller especificado',
                'monto' => (float) $pa->monto,
                'estado' => (string) $pa->estado,
                'voucher_numero' => $pa->voucher_numero,
                'voucher_fecha' => $pa->voucher_fecha?->toDateString(),
                'monto_pagado' => $montoPag,
                'saldo_pendiente' => $saldoAnterior,
                'regularizado_en_anio_cerrado' => false,
                'es_pago_anio_anterior' => true,
                'anio_recaudacion' => $anioRecNum,
                'grado_correspondiente' => $gradoNombre,
                // Datos para editar el pago de año anterior (solo Subdirectora, con el año de registro abierto)
                'cuenta_en_estadisticas' => (bool) $pa->cuenta_en_estadisticas,
                'anio_correspondiente' => $anioCorr,
                'grado_correspondiente_id' => $pa->grado_correspondiente_id !== null ? (int) $pa->grado_correspondiente_id : null,
                'taller_correspondiente_id' => $pa->taller_correspondiente_id !== null ? (int) $pa->taller_correspondiente_id : null,
                'anio_recaudacion_abierto' => $anioRecInfo !== null && ($anioRecInfo['estado'] ?? '') !== 'cerrado',
                'tiene_evidencia' => $pa->evidencia_drive_id !== null || $pa->evidencia_temp_path !== null,
                'evidencia_estado' => $pa->evidencia_estado,
                'nota' => $pa->nota,
                'motivo_anulacion' => $pa->estado === 'anulado' ? $pa->motivo_anulacion : null,
                'devoluciones' => $pa->devoluciones->map(fn ($d) => [
                    'id' => (int) $d->id,
                    'monto' => (float) $d->monto,
                    'fecha' => $d->fecha?->toDateString(),
                    'motivo' => (string) $d->motivo,
                    'sigue_debiendo' => (bool) $d->sigue_debiendo,
                    'tiene_constancia' => $d->constancia_ubicacion !== null,
                ])->values()->all(),
                'anulado_en' => $pa->anulado_en?->format('d/m/Y'),
            ];

            if (isset($periodosPorAnio[$anioCorr])) {
                $periodosPorAnio[$anioCorr]['pagos'][] = $itemPago;
                $periodosPorAnio[$anioCorr]['pagado_anio'] = round($periodosPorAnio[$anioCorr]['pagado_anio'] + $montoPag, 2);
                $periodosPorAnio[$anioCorr]['deuda_anio'] = round($periodosPorAnio[$anioCorr]['deuda_anio'] + $saldoAnterior, 2);
            } else {
                $periodosPorAnio[$anioCorr] = [
                    'anio' => $anioCorr,
                    'estado_anio' => 'historico',
                    'grado' => $gradoNombre,
                    'seccion' => '',
                    'estado_matricula' => 'historico',
                    'taller_codigo' => $tallerHist['codigo'] ?? 'ANT',
                    'taller_nombre' => $tallerHist['nombre'] ?? 'Regularización histórica',
                    'origen_asignacion' => 'regularizacion_historica',
                    'pagado_anio' => round($montoPag, 2),
                    'deuda_anio' => round($saldoAnterior, 2),
                    'pagos' => [$itemPago],
                    'cambios' => [],
                ];
            }
        }

        krsort($periodosPorAnio);
        $periodos = array_values($periodosPorAnio);

        $comunicaciones = ComunicacionApoderado::query()
            ->where('estudiante_id', $estudianteId)
            ->orderByDesc('enviada_en')
            ->get()
            ->map(function (ComunicacionApoderado $com) use ($mapaAnios) {
                $anioNum = $mapaAnios->get((int) $com->anio_escolar_id)['anio'] ?? null;

                return [
                    'id' => (int) $com->id,
                    'anio' => $anioNum,
                    'telefono_destino' => (string) $com->telefono_destino,
                    'canal' => (string) $com->canal,
                    'asunto' => (string) $com->asunto,
                    'mensaje' => (string) $com->mensaje,
                    'enviada_en' => $com->enviada_en?->format('d/m/Y H:i'),
                ];
            })
            ->values()
            ->all();

        return [
            'estudiante' => $estudiante,
            'apoderado' => $apoderado,
            'totales' => [
                'anios_cursados' => count($periodos),
                'total_pagado' => round($totalHistoricoPagado, 2),
                'total_deuda' => round($totalHistoricoDeuda, 2),
                'comunicaciones_registradas' => count($comunicaciones),
            ],
            'periodos' => $periodos,
            'comunicaciones' => $comunicaciones,
        ];
    }

    /**
     * @return array{texto: string, estudiante: array<string, mixed>, totales: array<string, mixed>}
     */
    public function resumenTextoHistorial(int $estudianteId): array
    {
        $ficha = $this->fichaHistoricaEstudiante($estudianteId);
        $estudiante = $ficha['estudiante'];
        $totales = $ficha['totales'];
        $periodos = $ficha['periodos'];

        $lineas = [
            '--- HISTORIAL DE TALLERES Y PAGOS ---',
            'Estudiante: '.($estudiante['nombre_completo'] ?? "Estudiante #{$estudianteId}"),
        ];

        if (! empty($estudiante['numero_documento'])) {
            $tipo = strtoupper((string) ($estudiante['tipo_documento'] ?? 'DOC'));
            $lineas[] = "Documento: {$tipo} {$estudiante['numero_documento']}";
        }

        if ($periodos === []) {
            $lineas[] = 'Sin inscripciones registradas en talleres técnicos.';
        } else {
            foreach ($periodos as $per) {
                $gradoSec = trim(($per['grado'] ?? '').' '.($per['seccion'] ?? ''));
                $lineas[] = sprintf(
                    '- Año %d (%s - %s): Pagado S/ %s',
                    $per['anio'],
                    $gradoSec !== '' ? $gradoSec : 'Sin sección',
                    $per['taller_nombre'],
                    number_format((float) $per['pagado_anio'], 2),
                );

                $pendientes = [];
                foreach ($per['pagos'] as $pago) {
                    if (($pago['estado'] ?? '') === 'deuda') {
                        $pendientes[] = sprintf('%s (Sin registro · S/ %s)', $pago['concepto'], number_format((float) $pago['monto'], 2));
                    } elseif (($pago['estado'] ?? '') === 'parcial') {
                        $pendientes[] = sprintf(
                            '%s (Pago parcial · Abonó: S/ %s · Falta: S/ %s)',
                            $pago['concepto'],
                            number_format((float) ($pago['monto_pagado'] ?? 0), 2),
                            number_format((float) ($pago['saldo_pendiente'] ?? 0), 2),
                        );
                    }
                }

                if ($pendientes !== []) {
                    $lineas[] = '  Pendiente: '.implode(', ', $pendientes);
                }
            }
        }

        $lineas[] = sprintf(
            'Total histórico pagado: S/ %s',
            number_format((float) ($totales['total_pagado'] ?? 0), 2),
        );

        return [
            'texto' => implode("\n", $lineas),
            'estudiante' => $estudiante,
            'totales' => $totales,
        ];
    }
}

<?php

namespace App\Modules\GestionTalleres\Database\Seeders;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class TalleresYPagosDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        /** @var AnioEscolarService $anioService */
        $anioService = app(AnioEscolarService::class);
        /** @var TalleresCatalogoService $talleresCatalogo */
        $talleresCatalogo = app(TalleresCatalogoService::class);
        /** @var EstudiantesLookupService $estudiantesLookup */
        $estudiantesLookup = app(EstudiantesLookupService::class);

        $anios = collect($anioService->listarAnios())->keyBy('anio');
        $anio2024 = $anios->get(2024);
        $anio2025 = $anios->get(2025);
        $anio2026 = $anios->get(2026);
        $grados = $anioService->gradosActivos();
        $talleres = $talleresCatalogo->talleresActivos();

        if (! $anio2026 || $talleres === []) {
            return;
        }

        $usuarioIdReferencia = (int) (Auth::id() ?? 1);

        $gradosSuperioresIds = array_values(array_map(
            fn (array $g) => (int) $g['id'],
            array_filter($grados, fn (array $g) => $g['numero'] >= 3),
        ));

        // 1. Modulos formativos y Conceptos de Pago para 2024, 2025 y 2026 en los 10 talleres
        $conceptosPorAnioYTaller = [];

        foreach ([$anio2024, $anio2025, $anio2026] as $anio) {
            if (! $anio) {
                continue;
            }
            $anioId = (int) $anio['id'];
            $numAnio = (int) $anio['anio'];

            foreach ($talleres as $idxTaller => $taller) {
                $tallerId = (int) $taller['id'];

                if ($numAnio >= 2025) {
                    foreach ($grados as $g) {
                        ModuloFormativo::updateOrCreate(
                            [
                                'anio_escolar_id' => $anioId,
                                'taller_id' => $tallerId,
                                'grado_id' => (int) $g['id'],
                            ],
                            [
                                'nombre' => sprintf('Módulo Técnico %s - %s', $taller['nombre'], $g['nombre']),
                                'descripcion' => sprintf('Competencias técnicas y proyectos productivos de %s para %s de secundaria.', $taller['nombre'], $g['nombre']),
                                'activo' => true,
                            ],
                        );
                    }
                }

                $baseMateriales = 35.00 + (($idxTaller % 4) * 5.00) + ($numAnio === 2026 ? 5.00 : 0.00);
                $baseMantenimiento = 20.00 + (($idxTaller % 3) * 5.00);

                $c1 = ConceptoPago::updateOrCreate(
                    [
                        'anio_escolar_id' => $anioId,
                        'taller_id' => $tallerId,
                        'nombre' => "Cuota de Materiales e Insumos {$numAnio}",
                    ],
                    [
                        'monto' => $baseMateriales,
                        'orden' => 1,
                        'grado_ids' => null,
                        'seccion_ids' => null,
                        'activo' => true,
                    ],
                );

                $c2 = ConceptoPago::updateOrCreate(
                    [
                        'anio_escolar_id' => $anioId,
                        'taller_id' => $tallerId,
                        'nombre' => "Mantenimiento de Equipos y Herramientas {$numAnio}",
                    ],
                    [
                        'monto' => $baseMantenimiento,
                        'orden' => 2,
                        'grado_ids' => null,
                        'seccion_ids' => null,
                        'activo' => true,
                    ],
                );

                $listaConceptos = [$c1, $c2];

                if ($numAnio === 2026 && $gradosSuperioresIds !== []) {
                    $c3 = ConceptoPago::updateOrCreate(
                        [
                            'anio_escolar_id' => $anioId,
                            'taller_id' => $tallerId,
                            'nombre' => 'Guía de Prácticas y Seguridad Industrial (3ro a 5to)',
                        ],
                        [
                            'monto' => 15.00,
                            'orden' => 3,
                            'grado_ids' => $gradosSuperioresIds,
                            'seccion_ids' => null,
                            'activo' => true,
                        ],
                    );
                    $listaConceptos[] = $c3;
                }

                $conceptosPorAnioYTaller[$anioId][$tallerId] = $listaConceptos;
            }
        }

        // 2. Inscripciones en talleres y estados de pago realistas en 2024, 2025 y 2026
        // Guardamos el taller asignado a cada estudiante para mantener continuidad anual realista
        $tallerPrevioPorEstudiante = [];
        $cantidadTalleres = count($talleres);

        foreach ([$anio2024, $anio2025, $anio2026] as $anio) {
            if (! $anio) {
                continue;
            }
            $anioId = (int) $anio['id'];
            $numAnio = (int) $anio['anio'];

            $matriculasAnio = $estudiantesLookup->matriculasDelAnio($anioId);
            if ($matriculasAnio === []) {
                continue;
            }

            $matIds = array_map(fn (array $m) => (int) $m['matricula_id'], $matriculasAnio);
            $detalleMats = $estudiantesLookup->matriculasPorIds($matIds);

            foreach ($matriculasAnio as $pos => $matSimple) {
                $estId = (int) $matSimple['estudiante_id'];
                $matId = (int) $matSimple['matricula_id'];
                $matDet = $detalleMats[$matId] ?? null;
                if (! $matDet) {
                    continue;
                }

                // En 2026 dejamos a proposito ~10 alumnos de 1ro SIN taller asignado para probar /talleres/asignacion
                if ($numAnio === 2026 && (int) $matDet['grado_numero'] === 1 && $pos >= 6) {
                    continue;
                }

                $teniaPrevio = isset($tallerPrevioPorEstudiante[$estId]);
                $tallerElegidoId = $teniaPrevio
                    ? $tallerPrevioPorEstudiante[$estId]
                    : (int) $talleres[$estId % $cantidadTalleres]['id'];

                $origen = $teniaPrevio ? 'heredado' : 'primera_asignacion';
                $tallerPrevioPorEstudiante[$estId] = $tallerElegidoId;

                $inscripcion = InscripcionTaller::firstOrCreate(
                    [
                        'estudiante_id' => $estId,
                        'anio_escolar_id' => $anioId,
                    ],
                    [
                        'matricula_id' => $matId,
                        'taller_id' => $tallerElegidoId,
                        'origen' => $origen,
                        'asignado_por' => $usuarioIdReferencia,
                        'fecha_asignacion' => "{$numAnio}-03-04",
                    ],
                );

                $conceptosTaller = $conceptosPorAnioYTaller[$anioId][(int) $inscripcion->taller_id] ?? [];
                foreach ($conceptosTaller as $idxConcepto => $concepto) {
                    if (! $concepto->aplicaAMatricula((int) $matDet['grado_id'], (int) $matDet['seccion_id'])) {
                        continue;
                    }

                    // Distribucion realista de pagos y deudas:
                    // - En 2024 casi todo pagado (salvo 2 alumnos con deuda antigua)
                    // - En 2025 ~80% pagado y ~20% con deuda de anio cerrado (ideal para probar Regularizacion de Subdirectora!)
                    // - En 2026 mezcla rica: al dia, pago parcial (1er concepto pagado, 2do/3ro en deuda) y deuda total
                    $estaPagado = false;
                    $regularizadoCerrado = false;

                    if ($numAnio === 2024) {
                        $estaPagado = ($estId % 11 !== 0) || $idxConcepto === 0;
                    } elseif ($numAnio === 2025) {
                        $estaPagado = ($estId % 5 !== 0) || ($idxConcepto === 0 && $estId % 10 !== 0);
                        $regularizadoCerrado = $estaPagado && ($estId % 13 === 0) && $idxConcepto === 1;
                    } else {
                        if ($estId % 4 === 0) {
                            $estaPagado = true; // 100% al dia
                        } elseif ($estId % 4 === 1) {
                            $estaPagado = ($idxConcepto === 0); // Pago parcial
                        } elseif ($estId % 4 === 2) {
                            $estaPagado = false; // Deuda completa
                        } else {
                            $estaPagado = ($idxConcepto <= 1);
                        }
                    }

                    $diaRecibo = str_pad((string) (($estId % 25) + 1), 2, '0', STR_PAD_LEFT);
                    $fechaVoucher = $regularizadoCerrado
                        ? '2026-03-15'
                        : sprintf('%d-0%d-%s', $numAnio, min(9, 3 + $idxConcepto), $diaRecibo);

                    PagoEstudiante::firstOrCreate(
                        [
                            'inscripcion_id' => $inscripcion->id,
                            'concepto_pago_id' => $concepto->id,
                        ],
                        [
                            'monto' => $concepto->monto,
                            'estado' => $estaPagado ? 'pagado' : 'deuda',
                            'voucher_numero' => $estaPagado
                                ? sprintf('B%d-%05d', $numAnio % 100, $inscripcion->id * 10 + $idxConcepto + 1)
                                : null,
                            'voucher_fecha' => $estaPagado ? $fechaVoucher : null,
                            'monto_pagado' => $estaPagado ? $concepto->monto : null,
                            'regularizado_en_anio_cerrado' => $regularizadoCerrado,
                            'nota' => $regularizadoCerrado
                                ? 'Regularizado en Subdirección de Talleres con recibo físico.'
                                : null,
                        ],
                    );
                }
            }
        }

        // 3. Algunos cambios de taller historicos en 2026 (tabla soloAgregar: insertar solo si esta vacia)
        if (CambioTaller::query()->count() === 0 && count($talleres) >= 3) {
            $inscripcionesMuestra = InscripcionTaller::query()
                ->where('anio_escolar_id', (int) $anio2026['id'])
                ->limit(4)
                ->get();

            $motivosCambio = [
                'Recomendación médica por alergia al polvo de aserrín presentada por el apoderado.',
                'Reubicación autorizada por Subdirección de Talleres según vocación técnica del estudiante.',
                'Nivelación de metas de atención entre talleres técnicos del mismo grado.',
                'Solicitud fundamentada del padre de familia al inicio del primer bimestre.',
            ];

            foreach ($inscripcionesMuestra as $k => $ins) {
                $tallerActualId = (int) $ins->taller_id;
                $tallerAnterior = collect($talleres)->first(fn (array $t) => (int) $t['id'] !== $tallerActualId);
                if (! $tallerAnterior) {
                    continue;
                }

                $matInfo = $estudiantesLookup->matriculaDe((int) $ins->estudiante_id, (int) $anio2026['id']);
                $secId = (int) ($matInfo['seccion_id'] ?? 0);
                if ($secId <= 0) {
                    continue;
                }

                CambioTaller::create([
                    'inscripcion_id' => $ins->id,
                    'taller_origen_id' => (int) $tallerAnterior['id'],
                    'taller_destino_id' => $tallerActualId,
                    'seccion_origen_id' => $secId,
                    'seccion_destino_id' => $secId,
                    'fecha_cambio' => '2026-03-14',
                    'motivo' => $motivosCambio[$k % count($motivosCambio)],
                    'transferencia_cuota' => $k % 2 === 0,
                    'registrado_por' => $usuarioIdReferencia,
                    'creado_en' => now()->subDays(30 - $k * 3),
                ]);
            }
        }

        // 3b. Trayectorias para probar el historial: la mitad de los alumnos que en 2026 cursan 3ro
        // estuvieron en 1ro y 2do en un taller y en 3ro pasan a otro (especialidad distinta).
        $this->aplicarCambioDeTallerEnTercero($talleres, $conceptosPorAnioYTaller, $estudiantesLookup, $anio2026);

        // 4. Comunicaciones previas por WhatsApp al apoderado (soloAgregar: insertar solo si esta vacia)
        if (ComunicacionApoderado::query()->count() === 0) {
            $pagosDeuda = PagoEstudiante::query()
                ->where('estado', 'deuda')
                ->with('inscripcion')
                ->limit(8)
                ->get();

            foreach ($pagosDeuda as $idx => $pago) {
                $ins = $pago->inscripcion;
                if (! $ins || (int) $ins->anio_escolar_id !== (int) $anio2026['id']) {
                    continue;
                }

                $estId = (int) $ins->estudiante_id;
                $contacto = $estudiantesLookup->contactoApoderado($estId);
                $tel = preg_replace('/\D+/', '', (string) ($contacto['telefono'] ?? '958410000')) ?: '958410000';
                if (strlen($tel) === 9) {
                    $tel = '51'.$tel;
                }

                ComunicacionApoderado::create([
                    'estudiante_id' => $estId,
                    'anio_escolar_id' => (int) $anio2026['id'],
                    'apoderado_id' => $contacto['apoderado_id'] ?? null,
                    'telefono_destino' => $tel,
                    'canal' => 'whatsapp',
                    'asunto' => 'Recordatorio de cuota de Taller Técnico 2026 - I.E. Politécnico R.S.L.G.',
                    'mensaje' => 'Estimado(a) apoderado(a), le recordamos regularizar la cuota de materiales pendiente en la Subdirección de Talleres. Muchas gracias.',
                    'usuario_id' => $usuarioIdReferencia,
                    'enviada_en' => now()->subDays(12 - $idx),
                ]);
            }
        }
    }

    /**
     * Idempotente: solo toca inscripciones 2026 de 3ro que siguen «heredadas» del mismo taller.
     * Cambia el taller y pasa sus cuotas a los conceptos del taller nuevo (mismo orden, mismo estado de pago).
     *
     * @param  list<array<string, mixed>>  $talleres
     * @param  array<int, array<int, list<ConceptoPago>>>  $conceptosPorAnioYTaller
     * @param  array<string, mixed>|null  $anio2026
     */
    private function aplicarCambioDeTallerEnTercero(array $talleres, array $conceptosPorAnioYTaller, EstudiantesLookupService $estudiantesLookup, ?array $anio2026): void
    {
        if (! $anio2026 || count($talleres) < 2) {
            return;
        }
        $anioId = (int) $anio2026['id'];
        $idsTalleres = array_map(fn (array $t) => (int) $t['id'], $talleres);

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioId)
            ->where('origen', 'heredado')
            ->whereNotNull('taller_id')
            ->whereNotIn('id', CambioTaller::query()->select('inscripcion_id'))
            ->orderBy('estudiante_id')
            ->get();
        $detalle = $estudiantesLookup->matriculasPorIds($inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all());

        foreach ($inscripciones as $ins) {
            $estId = (int) $ins->estudiante_id;
            $mat = $detalle[(int) $ins->matricula_id] ?? null;
            if ($mat === null || (int) ($mat['grado_numero'] ?? 0) !== 3 || $estId % 2 !== 0) {
                continue;
            }

            $posActual = array_search((int) $ins->taller_id, $idsTalleres, true);
            $nuevoTallerId = $idsTalleres[(((int) $posActual) + 3) % count($idsTalleres)];

            $conceptosNuevos = array_values(array_filter(
                $conceptosPorAnioYTaller[$anioId][$nuevoTallerId] ?? [],
                fn (ConceptoPago $c) => $c->aplicaAMatricula((int) $mat['grado_id'], (int) $mat['seccion_id']),
            ));

            DB::transaction(function () use ($ins, $nuevoTallerId, $conceptosNuevos) {
                $ins->update([
                    'taller_id' => $nuevoTallerId,
                    'origen' => 'primera_asignacion',
                    'fecha_asignacion' => '2026-03-04',
                ]);

                $pagos = PagoEstudiante::query()->where('inscripcion_id', $ins->id)->orderBy('id')->get();
                foreach ($pagos as $i => $pago) {
                    $concepto = $conceptosNuevos[$i] ?? null;
                    if ($concepto === null) {
                        $pago->update(['monto' => 0, 'monto_pagado' => 0, 'estado' => 'pagado', 'nota' => 'Cuota no aplica en el taller asignado en 3ro.']);

                        continue;
                    }
                    $pago->update([
                        'concepto_pago_id' => $concepto->id,
                        'monto' => $concepto->monto,
                        'monto_pagado' => $pago->estado === 'pagado' ? $concepto->monto : $pago->monto_pagado,
                    ]);
                }
            });
        }
    }
}

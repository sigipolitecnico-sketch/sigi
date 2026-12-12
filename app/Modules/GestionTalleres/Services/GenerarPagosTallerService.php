<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;

final class GenerarPagosTallerService
{
    public function __construct(
        private readonly EstudiantesLookupService $estudiantesLookup,
    ) {}

    /**
     * Genera las filas faltantes en pagos_estudiante para los conceptos activos vigentes
     * del taller actual de la inscripcion (respetando el alcance por grado/seccion de cada concepto).
     * Si el alumno retorna a un taller previo del mismo anio, reutiliza sus filas existentes.
     *
     * @return list<PagoEstudiante>
     */
    public function sincronizarParaInscripcion(InscripcionTaller $inscripcion, bool $reactivarTransferidos = false): array
    {
        if ($inscripcion->taller_id === null || (int) $inscripcion->taller_id <= 0) {
            return [];
        }

        $conceptosActivos = ConceptoPago::query()
            ->where('anio_escolar_id', (int) $inscripcion->anio_escolar_id)
            ->where('taller_id', (int) $inscripcion->taller_id)
            ->where('activo', true)
            ->orderBy('orden')
            ->orderBy('id')
            ->get();

        if ($conceptosActivos->isEmpty()) {
            return [];
        }

        $matriculas = $this->estudiantesLookup->matriculasPorIds([(int) $inscripcion->matricula_id]);
        $mat = $matriculas[(int) $inscripcion->matricula_id] ?? null;
        $gradoId = $mat !== null ? (int) $mat['grado_id'] : null;
        $seccionId = $mat !== null ? (int) $mat['seccion_id'] : null;

        $conceptosAplicables = $conceptosActivos
            ->filter(fn (ConceptoPago $c) => $c->aplicaAMatricula($gradoId, $seccionId))
            ->values();

        if ($conceptosAplicables->isEmpty()) {
            return [];
        }

        $existentes = PagoEstudiante::query()
            ->where('inscripcion_id', (int) $inscripcion->id)
            ->whereIn('concepto_pago_id', $conceptosAplicables->pluck('id')->all())
            ->get()
            ->keyBy('concepto_pago_id');

        $filas = [];

        foreach ($conceptosAplicables as $concepto) {
            /** @var PagoEstudiante|null $previo */
            $previo = $existentes->get($concepto->id);

            if ($previo !== null) {
                if ($reactivarTransferidos && $previo->estado === 'transferido') {
                    $previo->fill([
                        'estado' => 'deuda',
                        'transferido_a_id' => null,
                        'voucher_numero' => null,
                        'voucher_fecha' => null,
                        'monto_pagado' => null,
                        'regularizado_en_anio_cerrado' => false,
                        'evidencia_drive_id' => null,
                        'evidencia_nombre' => null,
                        'evidencia_mime' => null,
                        'evidencia_estado' => null,
                        'evidencia_temp_path' => null,
                    ]);
                    $previo->save();
                }

                $filas[] = $previo;

                continue;
            }

            $filas[] = PagoEstudiante::create([
                'inscripcion_id' => (int) $inscripcion->id,
                'concepto_pago_id' => (int) $concepto->id,
                'monto' => $concepto->monto,
                'estado' => 'deuda',
            ]);
        }

        return $filas;
    }

    /**
     * Cuando la Subdirectora crea o reactiva un concepto de pago en un taller con alumnos
     * ya inscritos en ese anio, genera las filas de deuda faltantes unicamente en los
     * estudiantes cuyo grado/seccion coincida con el alcance del concepto.
     */
    public function sincronizarParaConcepto(ConceptoPago $concepto): int
    {
        if (! $concepto->activo) {
            return 0;
        }

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', (int) $concepto->anio_escolar_id)
            ->where('taller_id', (int) $concepto->taller_id)
            ->get();

        if ($inscripciones->isEmpty()) {
            return 0;
        }

        $mapaMatriculas = $this->estudiantesLookup->matriculasPorIds(
            $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all()
        );

        $yaCreadas = PagoEstudiante::query()
            ->where('concepto_pago_id', (int) $concepto->id)
            ->whereIn('inscripcion_id', $inscripciones->pluck('id')->all())
            ->pluck('inscripcion_id')
            ->flip();

        $creados = 0;

        foreach ($inscripciones as $inscripcion) {
            if ($yaCreadas->has($inscripcion->id)) {
                continue;
            }

            $mat = $mapaMatriculas[(int) $inscripcion->matricula_id] ?? null;
            if ($mat === null || $mat['estado'] === 'anulada') {
                continue;
            }

            if (! $concepto->aplicaAMatricula((int) $mat['grado_id'], (int) $mat['seccion_id'])) {
                continue;
            }

            PagoEstudiante::create([
                'inscripcion_id' => (int) $inscripcion->id,
                'concepto_pago_id' => (int) $concepto->id,
                'monto' => $concepto->monto,
                'estado' => 'deuda',
            ]);
            $creados++;
        }

        return $creados;
    }
}

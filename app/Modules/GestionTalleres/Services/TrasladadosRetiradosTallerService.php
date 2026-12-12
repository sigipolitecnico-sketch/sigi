<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\OficinaMatricula\Contracts\SincronizacionMatriculaTalleresService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class TrasladadosRetiradosTallerService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly SincronizacionMatriculaTalleresService $sincronizacionOficina,
        private readonly GenerarPagosTallerService $generarPagos,
    ) {}

    /**
     * Lista los estudiantes en situacion 'trasladado' o 'retirado' del anio escolar
     * (mostrando su taller opcional o "Sin taller registrado"), junto con los estudiantes
     * activos elegibles para registrar una nueva salida desde Subdireccion de Talleres.
     *
     * @return array{
     *   salidas: list<array<string, mixed>>,
     *   activos_elegibles: list<array<string, mixed>>,
     *   resumen: array{total:int, trasladados:int, retirados:int, sin_taller:int}
     * }
     */
    public function datosDelAnio(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return [
                'salidas' => [],
                'activos_elegibles' => [],
                'resumen' => ['total' => 0, 'trasladados' => 0, 'retirados' => 0, 'sin_taller' => 0],
            ];
        }

        $matriculas = $this->estudiantesLookup->matriculasNoAnuladasDelAnio($anioEscolarId);
        if ($matriculas === []) {
            return [
                'salidas' => [],
                'activos_elegibles' => [],
                'resumen' => ['total' => 0, 'trasladados' => 0, 'retirados' => 0, 'sin_taller' => 0],
            ];
        }

        $estudianteIds = array_values(array_unique(array_map(fn (array $m) => (int) $m['estudiante_id'], $matriculas)));
        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->get();

        $insPorMatricula = [];
        $insPorEstudiante = [];
        foreach ($inscripciones as $ins) {
            $insPorMatricula[(int) $ins->matricula_id] = $ins;
            $insPorEstudiante[(int) $ins->estudiante_id] = $ins;
        }

        $tallerIds = $inscripciones
            ->pluck('taller_id')
            ->filter(fn ($id) => $id !== null && (int) $id > 0)
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $mapaTalleres = $this->talleresCatalogo->talleresPorIds($tallerIds);

        $salidas = [];
        $activosElegibles = [];
        $trasladadosCount = 0;
        $retiradosCount = 0;
        $sinTallerCount = 0;

        foreach ($matriculas as $mat) {
            $matId = (int) $mat['matricula_id'];
            $estId = (int) $mat['estudiante_id'];
            $estado = (string) $mat['estado'];
            $est = $mapaEstudiantes[$estId] ?? null;
            /** @var InscripcionTaller|null $ins */
            $ins = $insPorMatricula[$matId] ?? $insPorEstudiante[$estId] ?? null;

            $tallerId = $ins?->taller_id !== null ? (int) $ins->taller_id : null;
            $tallerInfo = $tallerId !== null ? ($mapaTalleres[$tallerId] ?? null) : null;

            $base = [
                'matricula_id' => $matId,
                'estudiante_id' => $estId,
                'inscripcion_id' => $ins !== null ? (int) $ins->id : null,
                'nombre_completo' => $est['nombre_completo'] ?? "Estudiante #{$estId}",
                'tipo_documento' => $est['tipo_documento'] ?? null,
                'numero_documento' => $est['numero_documento'] ?? null,
                'codigo_siagie' => $est['codigo_siagie'] ?? null,
                'seccion_id' => (int) $mat['seccion_id'],
                'grado_id' => (int) $mat['grado_id'],
                'grado_numero' => (int) $mat['grado_numero'],
                'grado' => (string) $mat['grado'],
                'seccion' => (string) $mat['seccion'],
                'estado_matricula' => $estado,
                'fecha_salida' => $est['fecha_salida'] ?? null,
                'motivo_salida' => $est['motivo_salida'] ?? null,
                'taller_id' => $tallerId,
                'taller_codigo' => $tallerInfo['codigo'] ?? null,
                'taller_nombre' => $tallerInfo['nombre'] ?? 'Sin taller registrado',
            ];

            if (in_array($estado, ['trasladado', 'retirado'], true)) {
                if ($estado === 'trasladado') {
                    $trasladadosCount++;
                } else {
                    $retiradosCount++;
                }
                if ($tallerId === null) {
                    $sinTallerCount++;
                }
                $salidas[] = $base;
            } elseif ($estado === 'matriculado') {
                $activosElegibles[] = $base;
            }
        }

        $ordenar = fn (array $lista) => collect($lista)
            ->sortBy(fn (array $f) => sprintf('%02d-%s-%s', $f['grado_numero'], $f['seccion'], mb_strtolower($f['nombre_completo'])))
            ->values()
            ->all();

        return [
            'salidas' => $ordenar($salidas),
            'activos_elegibles' => $ordenar($activosElegibles),
            'resumen' => [
                'total' => count($salidas),
                'trasladados' => $trasladadosCount,
                'retirados' => $retiradosCount,
                'sin_taller' => $sinTallerCount,
            ],
        ];
    }

    /**
     * Marca a un estudiante activo del anio abierto como 'trasladado' o 'retirado' con fecha,
     * sincronizando con Oficina y Matricula por contrato y conservando o registrando su taller opcional.
     *
     * @param  array<string, mixed>  $datos
     */
    public function registrarSalida(int $anioEscolarId, array $datos, int $usuarioId): void
    {
        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden registrar traslados ni retiros en un año escolar cerrado.',
            ]);
        }

        $matriculaId = (int) ($datos['matricula_id'] ?? 0);
        $situacion = (string) ($datos['situacion'] ?? '');
        $fechaSalida = trim((string) ($datos['fecha_salida'] ?? ''));
        $motivo = trim((string) ($datos['motivo'] ?? ''));
        $tallerId = isset($datos['taller_id']) && is_numeric($datos['taller_id']) && (int) $datos['taller_id'] > 0
            ? (int) $datos['taller_id']
            : null;

        if (! in_array($situacion, ['trasladado', 'retirado'], true)) {
            throw ValidationException::withMessages([
                'situacion' => 'Seleccione Trasladado o Retirado.',
            ]);
        }

        if ($fechaSalida === '') {
            $fechaSalida = now()->toDateString();
        }

        if ($motivo === '') {
            $motivo = 'Registrado en apartado Trasladados y Retirados de Subdirección de Talleres';
        }

        $mat = $this->estudiantesLookup->matriculasPorIds([$matriculaId])[$matriculaId] ?? null;
        if ($mat === null || (int) $mat['anio_escolar_id'] !== $anioEscolarId || $mat['estado'] === 'anulada') {
            throw ValidationException::withMessages([
                'matricula_id' => 'La matrícula seleccionada no pertenece al año escolar actual.',
            ]);
        }

        if ($tallerId !== null) {
            $talleres = $this->talleresCatalogo->talleresPorIds([$tallerId]);
            if (! isset($talleres[$tallerId])) {
                throw ValidationException::withMessages([
                    'taller_id' => 'Seleccione un taller técnico válido o déjelo sin taller registrado.',
                ]);
            }
        }

        DB::transaction(function () use ($anioEscolarId, $mat, $matriculaId, $situacion, $fechaSalida, $motivo, $tallerId, $usuarioId) {
            $this->sincronizacionOficina->registrarSalida(
                matriculaId: $matriculaId,
                nuevoEstado: $situacion,
                fechaSalida: $fechaSalida,
                motivo: $motivo,
            );

            $estudianteId = (int) $mat['estudiante_id'];
            $inscripcion = InscripcionTaller::query()
                ->where('estudiante_id', $estudianteId)
                ->where('anio_escolar_id', $anioEscolarId)
                ->first();

            if ($inscripcion === null) {
                $inscripcion = InscripcionTaller::create([
                    'matricula_id' => $matriculaId,
                    'estudiante_id' => $estudianteId,
                    'anio_escolar_id' => $anioEscolarId,
                    'taller_id' => $tallerId,
                    'origen' => 'primera_asignacion',
                    'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                    'fecha_asignacion' => $fechaSalida,
                ]);
            } elseif ($tallerId !== null && $inscripcion->taller_id !== $tallerId) {
                // Solo se cambia si se eligió un taller; dejar el campo vacío NUNCA borra el taller que ya tenía.
                $inscripcion->fill([
                    'taller_id' => $tallerId,
                    'asignado_por' => $usuarioId > 0 ? $usuarioId : $inscripcion->asignado_por,
                ])->save();
            }

            if ($inscripcion->taller_id !== null) {
                $this->generarPagos->sincronizarParaInscripcion($inscripcion);
            }

            AuditoriaService::registrar(
                'registrar_salida_taller',
                $inscripcion,
                null,
                [
                    'matricula_id' => $matriculaId,
                    'estudiante_id' => $estudianteId,
                    'situacion' => $situacion,
                    'fecha_salida' => $fechaSalida,
                    'taller_id' => $inscripcion->taller_id,
                ],
                $motivo,
            );
        });
    }

    /**
     * Actualiza el taller opcional (o lo deja en NULL = "Sin taller registrado") de un estudiante
     * trasladado o retirado mientras el anio escolar permanezca abierto.
     */
    public function actualizarTallerOpcional(
        int $matriculaId,
        int $anioEscolarId,
        ?int $tallerId,
        int $usuarioId,
    ): void {
        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar está cerrado y es de solo lectura.',
            ]);
        }

        $mat = $this->estudiantesLookup->matriculasPorIds([$matriculaId])[$matriculaId] ?? null;
        if ($mat === null || (int) $mat['anio_escolar_id'] !== $anioEscolarId || ! in_array($mat['estado'], ['trasladado', 'retirado'], true)) {
            throw ValidationException::withMessages([
                'matricula_id' => 'Solo puede editarse el taller opcional de estudiantes trasladados o retirados del año seleccionado.',
            ]);
        }

        if ($tallerId !== null && $tallerId > 0) {
            $talleres = $this->talleresCatalogo->talleresPorIds([$tallerId]);
            if (! isset($talleres[$tallerId])) {
                throw ValidationException::withMessages([
                    'taller_id' => 'Seleccione un taller técnico válido.',
                ]);
            }
        } else {
            $tallerId = null;
        }

        DB::transaction(function () use ($mat, $matriculaId, $anioEscolarId, $tallerId, $usuarioId) {
            $estudianteId = (int) $mat['estudiante_id'];
            $inscripcion = InscripcionTaller::query()
                ->where('estudiante_id', $estudianteId)
                ->where('anio_escolar_id', $anioEscolarId)
                ->first();

            $tallerAntes = $inscripcion?->taller_id;

            if ($inscripcion === null) {
                $inscripcion = InscripcionTaller::create([
                    'matricula_id' => $matriculaId,
                    'estudiante_id' => $estudianteId,
                    'anio_escolar_id' => $anioEscolarId,
                    'taller_id' => $tallerId,
                    'origen' => 'primera_asignacion',
                    'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                    'fecha_asignacion' => now()->toDateString(),
                ]);
            } else {
                $inscripcion->fill([
                    'taller_id' => $tallerId,
                    'asignado_por' => $usuarioId > 0 ? $usuarioId : $inscripcion->asignado_por,
                ])->save();
            }

            if ($tallerId !== null) {
                $this->generarPagos->sincronizarParaInscripcion($inscripcion);
            }

            AuditoriaService::registrar(
                'actualizar_taller_salida',
                $inscripcion,
                ['taller_id' => $tallerAntes],
                ['taller_id' => $tallerId],
                'Actualización de taller opcional en Trasladados y Retirados',
            );
        });
    }

    /**
     * Revierte un estudiante marcado por error como trasladado o retirado de vuelta a activo,
     * unicamente mientras el anio escolar permanezca abierto.
     */
    public function reactivar(int $matriculaId, int $anioEscolarId, string $motivo): void
    {
        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se puede revertir ni reactivar la matrícula en un año escolar cerrado.',
            ]);
        }

        $mat = $this->estudiantesLookup->matriculasPorIds([$matriculaId])[$matriculaId] ?? null;
        if ($mat === null || (int) $mat['anio_escolar_id'] !== $anioEscolarId) {
            throw ValidationException::withMessages([
                'matricula_id' => 'La matrícula seleccionada no pertenece al año escolar actual.',
            ]);
        }

        DB::transaction(function () use ($mat, $matriculaId, $anioEscolarId, $motivo) {
            $this->sincronizacionOficina->reactivarMatricula($matriculaId, $motivo);

            // Si tenia una inscripcion con taller_id = null, al volver a activo debe pasar a Asignacion Inicial
            // salvo que ya tuviera un taller real asignado. (Sin borrado fisico: conservamos la fila y se actualiza al asignar!)
            $inscripcion = InscripcionTaller::query()
                ->where('estudiante_id', (int) $mat['estudiante_id'])
                ->where('anio_escolar_id', $anioEscolarId)
                ->first();

            if ($inscripcion !== null) {
                AuditoriaService::registrar(
                    'reactivar_salida_taller',
                    $inscripcion,
                    ['estado_matricula' => $mat['estado']],
                    ['estado_matricula' => 'matriculado', 'taller_id' => $inscripcion->taller_id],
                    $motivo,
                );
            }
        });
    }
}

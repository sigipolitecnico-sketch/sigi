<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;

final class EstudiantesConsultaService implements EstudiantesLookupService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    public function estudiantes(array $estudianteIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $estudianteIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return Estudiante::query()
            ->whereIn('id', $ids)
            ->get([
                'id',
                'apellido_paterno',
                'apellido_materno',
                'nombres',
                'tipo_documento',
                'numero_documento',
                'codigo_siagie',
                'estado',
                'fecha_salida',
                'motivo_salida',
            ])
            ->mapWithKeys(fn (Estudiante $e) => [
                (int) $e->id => [
                    'id' => (int) $e->id,
                    'nombre_completo' => $e->nombreCompleto(),
                    'apellido_paterno' => (string) ($e->apellido_paterno ?? ''),
                    'apellido_materno' => $e->apellido_materno !== null ? (string) $e->apellido_materno : null,
                    'nombres' => (string) ($e->nombres ?? ''),
                    'tipo_documento' => $e->tipo_documento,
                    'numero_documento' => $e->numero_documento,
                    'codigo_siagie' => $e->codigo_siagie,
                    'estado_estudiante' => (string) ($e->estado ?? 'activo'),
                    'fecha_salida' => $e->fecha_salida?->toDateString(),
                    'motivo_salida' => $e->motivo_salida,
                ],
            ])
            ->all();
    }

    public function matriculaDe(int $estudianteId, int $anioEscolarId): ?array
    {
        if ($estudianteId <= 0 || $anioEscolarId <= 0) {
            return null;
        }

        $matricula = Matricula::query()
            ->where('estudiante_id', $estudianteId)
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('estado', '<>', 'anulada')
            ->first();

        if ($matricula === null) {
            return null;
        }

        $secciones = $this->anioEscolarService->seccionesPorIds([(int) $matricula->seccion_id]);
        $seccion = $secciones[(int) $matricula->seccion_id] ?? null;

        return [
            'matricula_id' => (int) $matricula->id,
            'grado' => (string) ($seccion['grado'] ?? ''),
            'seccion' => (string) ($seccion['letra'] ?? ''),
            'seccion_id' => (int) $matricula->seccion_id,
        ];
    }

    public function contactoApoderado(int $estudianteId): array
    {
        $vacio = [
            'apoderado_id' => null,
            'apoderado' => null,
            'tipo_documento' => null,
            'numero_documento' => null,
            'telefono' => null,
        ];

        if ($estudianteId <= 0) {
            return $vacio;
        }

        $estudiante = Estudiante::query()
            ->with('apoderado')
            ->find($estudianteId);

        $apoderado = $estudiante?->apoderado;
        if ($apoderado === null || ! $apoderado->activo) {
            return $vacio;
        }

        return [
            'apoderado_id' => (int) $apoderado->id,
            'apoderado' => $apoderado->nombreCompleto(),
            'tipo_documento' => $apoderado->tipo_documento,
            'numero_documento' => $apoderado->numero_documento,
            'telefono' => $apoderado->telefono,
        ];
    }

    public function contactosApoderados(array $estudianteIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $estudianteIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return Estudiante::query()
            ->with('apoderado')
            ->whereIn('id', $ids)
            ->get(['id', 'apoderado_id'])
            ->mapWithKeys(function (Estudiante $e) {
                $apoderado = $e->apoderado;
                if ($apoderado === null || ! $apoderado->activo) {
                    return [
                        (int) $e->id => [
                            'apoderado_id' => null,
                            'apoderado' => null,
                            'tipo_documento' => null,
                            'numero_documento' => null,
                            'telefono' => null,
                        ],
                    ];
                }

                return [
                    (int) $e->id => [
                        'apoderado_id' => (int) $apoderado->id,
                        'apoderado' => $apoderado->nombreCompleto(),
                        'tipo_documento' => $apoderado->tipo_documento,
                        'numero_documento' => $apoderado->numero_documento,
                        'telefono' => $apoderado->telefono,
                    ],
                ];
            })
            ->all();
    }

    public function matriculasDelAnio(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return [];
        }

        return Matricula::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('estado', 'matriculado')
            ->orderBy('id')
            ->get(['id', 'estudiante_id', 'seccion_id'])
            ->map(fn (Matricula $m) => [
                'matricula_id' => (int) $m->id,
                'estudiante_id' => (int) $m->estudiante_id,
                'seccion_id' => (int) $m->seccion_id,
            ])
            ->values()
            ->all();
    }

    public function matriculasNoAnuladasDelAnio(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return [];
        }

        $matriculas = Matricula::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('estado', '<>', 'anulada')
            ->orderBy('id')
            ->get(['id', 'estudiante_id', 'seccion_id', 'estado']);

        if ($matriculas->isEmpty()) {
            return [];
        }

        $seccionIds = $matriculas->pluck('seccion_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $mapaSecciones = $this->anioEscolarService->seccionesPorIds($seccionIds);

        return $matriculas
            ->map(function (Matricula $m) use ($mapaSecciones) {
                $sec = $mapaSecciones[(int) $m->seccion_id] ?? null;

                return [
                    'matricula_id' => (int) $m->id,
                    'estudiante_id' => (int) $m->estudiante_id,
                    'seccion_id' => (int) $m->seccion_id,
                    'grado_id' => (int) ($sec['grado_id'] ?? 0),
                    'grado_numero' => (int) ($sec['grado_numero'] ?? 0),
                    'grado' => (string) ($sec['grado'] ?? ''),
                    'seccion' => (string) ($sec['letra'] ?? ''),
                    'estado' => (string) $m->estado,
                ];
            })
            ->values()
            ->all();
    }

    public function matriculasPorIds(array $matriculaIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $matriculaIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        $matriculas = Matricula::query()
            ->whereIn('id', $ids)
            ->get(['id', 'estudiante_id', 'anio_escolar_id', 'seccion_id', 'tipo', 'estado']);

        $seccionIds = $matriculas->pluck('seccion_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $mapaSecciones = $this->anioEscolarService->seccionesPorIds($seccionIds);

        return $matriculas
            ->mapWithKeys(function (Matricula $m) use ($mapaSecciones) {
                $sec = $mapaSecciones[(int) $m->seccion_id] ?? null;

                return [
                    (int) $m->id => [
                        'matricula_id' => (int) $m->id,
                        'estudiante_id' => (int) $m->estudiante_id,
                        'anio_escolar_id' => (int) $m->anio_escolar_id,
                        'seccion_id' => (int) $m->seccion_id,
                        'grado_id' => (int) ($sec['grado_id'] ?? 0),
                        'grado_numero' => (int) ($sec['grado_numero'] ?? 0),
                        'grado' => (string) ($sec['grado'] ?? ''),
                        'seccion' => (string) ($sec['letra'] ?? ''),
                        'tipo' => (string) $m->tipo,
                        'estado' => (string) $m->estado,
                    ],
                ];
            })
            ->all();
    }
}

<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class DirectorioMatriculaService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listarMatriculas(int $anioEscolarId, array $filtros, int $porPagina = 20): LengthAwarePaginator
    {
        $seccionesActivas = $anioEscolarId > 0 ? $this->anioEscolarService->seccionesDelAnio($anioEscolarId) : [];

        $gradoId = isset($filtros['grado_id']) && is_numeric($filtros['grado_id']) ? (int) $filtros['grado_id'] : 0;
        $seccionId = isset($filtros['seccion_id']) && is_numeric($filtros['seccion_id']) ? (int) $filtros['seccion_id'] : 0;
        $estado = (string) ($filtros['estado'] ?? 'matriculado');
        $tipo = (string) ($filtros['tipo'] ?? 'todos');
        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        $query = Matricula::query()
            ->select('matriculas.*')
            ->join('estudiantes', 'estudiantes.id', '=', 'matriculas.estudiante_id')
            ->with('estudiante.apoderado')
            ->where('matriculas.anio_escolar_id', $anioEscolarId);

        if ($seccionId > 0) {
            $query->where('matriculas.seccion_id', $seccionId);
        } elseif ($gradoId > 0) {
            $idsDelGrado = collect($seccionesActivas)
                ->filter(fn (array $s) => (int) $s['grado_id'] === $gradoId)
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            // Incluye tambien secciones historicas (desactivadas) que pertenezcan a ese grado en ese anio
            $todosIdsMatricula = Matricula::query()
                ->where('anio_escolar_id', $anioEscolarId)
                ->distinct()
                ->pluck('seccion_id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $mapaHistorico = $this->anioEscolarService->seccionesPorIds($todosIdsMatricula);
            foreach ($mapaHistorico as $sec) {
                if ((int) $sec['grado_id'] === $gradoId) {
                    $idsDelGrado[] = (int) $sec['id'];
                }
            }

            $idsUnicos = array_values(array_unique($idsDelGrado));
            $query->whereIn('matriculas.seccion_id', $idsUnicos === [] ? [-1] : $idsUnicos);
        }

        if ($estado === 'vigentes') {
            $query->where('matriculas.estado', '<>', 'anulada');
        } elseif ($estado === 'salidas') {
            $query->whereIn('matriculas.estado', ['trasladado', 'retirado']);
        } elseif (in_array($estado, ['matriculado', 'trasladado', 'retirado', 'anulada'], true)) {
            $query->where('matriculas.estado', $estado);
        }

        if (in_array($tipo, ['nuevo', 'ratificacion', 'traslado'], true)) {
            $query->where('matriculas.tipo', $tipo);
        }

        if ($buscar !== '') {
            $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $buscar).'%';
            $query->where(function ($q) use ($buscar, $patron) {
                $q->where('estudiantes.numero_documento', 'ilike', $buscar.'%')
                    ->orWhereRaw('estudiantes.codigo_siagie::text LIKE ?', [$buscar.'%'])
                    ->orWhere('estudiantes.apellido_paterno', 'ilike', $patron)
                    ->orWhere('estudiantes.apellido_materno', 'ilike', $patron)
                    ->orWhere('estudiantes.nombres', 'ilike', $patron)
                    ->orWhereRaw(
                        "(COALESCE(estudiantes.apellido_paterno, '') || ' ' || COALESCE(estudiantes.apellido_materno, '') || ' ' || COALESCE(estudiantes.nombres, '')) ILIKE ?",
                        [$patron],
                    )
                    ->orWhereRaw(
                        "(COALESCE(estudiantes.apellido_paterno, '') || ' ' || COALESCE(estudiantes.nombres, '')) ILIKE ?",
                        [$patron],
                    );
            });
        }

        $paginado = $query
            ->orderBy('estudiantes.apellido_paterno')
            ->orderBy('estudiantes.apellido_materno')
            ->orderBy('estudiantes.nombres')
            ->orderByDesc('matriculas.id')
            ->paginate($porPagina)
            ->withQueryString();

        $seccionIdsPagina = collect($paginado->items())
            ->map(fn (Matricula $m) => (int) $m->seccion_id)
            ->unique()
            ->values()
            ->all();

        $mapaSecciones = $this->anioEscolarService->seccionesPorIds($seccionIdsPagina);

        return $paginado->through(fn (Matricula $m) => $this->transformarMatricula($m, $mapaSecciones));
    }

    /**
     * @return array{matriculados:int, ratificaciones:int, nuevos_traslados:int, trasladados_retirados:int}
     */
    public function metricasDelAnio(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return [
                'matriculados' => 0,
                'ratificaciones' => 0,
                'nuevos_traslados' => 0,
                'trasladados_retirados' => 0,
            ];
        }

        $base = Matricula::query()->where('anio_escolar_id', $anioEscolarId);

        return [
            'matriculados' => (clone $base)->where('estado', 'matriculado')->count(),
            'ratificaciones' => (clone $base)->where('estado', 'matriculado')->where('tipo', 'ratificacion')->count(),
            'nuevos_traslados' => (clone $base)->where('estado', 'matriculado')->whereIn('tipo', ['nuevo', 'traslado'])->count(),
            'trasladados_retirados' => (clone $base)->whereIn('estado', ['trasladado', 'retirado'])->count(),
        ];
    }

    /**
     * Construye los datos ordenados y agrupados por grado y seccion para exportar nomina (Excel y PDF).
     *
     * @return array{
     *   anio: array{id:int, anio:int, estado:string},
     *   alcance_etiqueta: string,
     *   situacion_etiqueta: string,
     *   condicion_etiqueta: string,
     *   estado_filtro: string,
     *   tipo_filtro: string,
     *   filtro_etiqueta: string,
     *   total_estudiantes: int,
     *   grupos: list<array{
     *     seccion_id:int,
     *     grado_id:int,
     *     grado_numero:int,
     *     grado:string,
     *     letra:string,
     *     estudiantes: list<array<string, mixed>>
     *   }>
     * }
     */
    public function nominaParaExportar(
        int $anioEscolarId,
        ?int $gradoId = null,
        ?int $seccionId = null,
        bool $incluirSalidas = false,
        ?string $estado = null,
        ?string $tipo = null,
    ): array {
        $anio = $this->anioEscolarService->obtener($anioEscolarId)
            ?? $this->anioEscolarService->anioActivo();

        $estadoNormalizado = trim((string) ($estado ?? ''));
        if ($estadoNormalizado === '') {
            $estadoEfectivo = $incluirSalidas ? 'vigentes' : 'matriculado';
        } elseif (in_array($estadoNormalizado, ['matriculado', 'salidas', 'trasladado', 'retirado', 'vigentes', 'anulada', 'todas'], true)) {
            $estadoEfectivo = $estadoNormalizado;
        } else {
            $estadoEfectivo = 'matriculado';
        }

        $tipoNormalizado = trim((string) ($tipo ?? 'todos'));
        $tipoEfectivo = in_array($tipoNormalizado, ['nuevo', 'ratificacion', 'traslado'], true)
            ? $tipoNormalizado
            : 'todos';

        $query = Matricula::query()
            ->with('estudiante.apoderado')
            ->where('anio_escolar_id', (int) $anio['id'])
            ->when($seccionId !== null && $seccionId > 0, fn ($q) => $q->where('seccion_id', $seccionId));

        if ($estadoEfectivo === 'vigentes') {
            $query->whereIn('estado', ['matriculado', 'trasladado', 'retirado']);
        } elseif ($estadoEfectivo === 'salidas') {
            $query->whereIn('estado', ['trasladado', 'retirado']);
        } elseif (in_array($estadoEfectivo, ['matriculado', 'trasladado', 'retirado', 'anulada'], true)) {
            $query->where('estado', $estadoEfectivo);
        }

        if ($tipoEfectivo !== 'todos') {
            $query->where('tipo', $tipoEfectivo);
        }

        $matriculas = $query->get();

        $todosIds = $matriculas->pluck('seccion_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        if ($seccionId !== null && $seccionId > 0) {
            $todosIds[] = $seccionId;
        }
        $mapaSecciones = $this->anioEscolarService->seccionesPorIds(array_values(array_unique($todosIds)));

        if ($gradoId !== null && $gradoId > 0 && ($seccionId === null || $seccionId <= 0)) {
            $matriculas = $matriculas->filter(function (Matricula $m) use ($mapaSecciones, $gradoId) {
                $sec = $mapaSecciones[(int) $m->seccion_id] ?? null;

                return $sec !== null && (int) $sec['grado_id'] === $gradoId;
            });
        }

        $grupos = $matriculas
            ->groupBy(fn (Matricula $m) => (int) $m->seccion_id)
            ->map(function ($items, $secId) use ($mapaSecciones) {
                $sec = $mapaSecciones[(int) $secId] ?? [
                    'id' => (int) $secId,
                    'grado_id' => 0,
                    'grado_numero' => 99,
                    'grado' => 'Sin grado',
                    'letra' => '-',
                ];

                $ordenados = $items
                    ->sortBy(fn (Matricula $m) => mb_strtolower($m->estudiante?->nombreCompleto() ?? ''))
                    ->values()
                    ->map(function (Matricula $m, int $idx) {
                        $est = $m->estudiante;
                        $apo = $est?->apoderado;

                        return [
                            'nro_orden' => $idx + 1,
                            'matricula_id' => (int) $m->id,
                            'estudiante_id' => (int) $m->estudiante_id,
                            'codigo_siagie' => $est?->codigo_siagie,
                            'tipo_documento' => $est?->tipo_documento,
                            'numero_documento' => $est?->numero_documento,
                            'apellido_paterno' => (string) ($est?->apellido_paterno ?? ''),
                            'apellido_materno' => $est?->apellido_materno,
                            'nombres' => (string) ($est?->nombres ?? ''),
                            'nombre_completo' => $est?->nombreCompleto() ?? '',
                            'tipo_matricula' => (string) $m->tipo,
                            'estado_matricula' => (string) $m->estado,
                            'motivo_anulacion' => $m->motivo_anulacion,
                            'fecha_matricula' => $m->fecha_matricula?->toDateString(),
                            'apoderado_nombre' => $apo?->nombreCompleto(),
                            'apoderado_telefono' => $apo?->telefono,
                            'direccion' => $est?->direccion,
                        ];
                    })
                    ->all();

                return [
                    'seccion_id' => (int) $sec['id'],
                    'grado_id' => (int) $sec['grado_id'],
                    'grado_numero' => (int) $sec['grado_numero'],
                    'grado' => (string) $sec['grado'],
                    'letra' => (string) $sec['letra'],
                    'estudiantes' => $ordenados,
                ];
            })
            ->sortBy(fn (array $g) => sprintf('%02d-%s', $g['grado_numero'], $g['letra']))
            ->values()
            ->all();

        $totalEstudiantes = array_sum(array_map(fn (array $g) => count($g['estudiantes']), $grupos));

        $alcanceEtiqueta = 'Todas las secciones';
        if ($seccionId !== null && $seccionId > 0 && isset($mapaSecciones[$seccionId])) {
            $alcanceEtiqueta = "{$mapaSecciones[$seccionId]['grado']} {$mapaSecciones[$seccionId]['letra']}";
        } elseif ($gradoId !== null && $gradoId > 0) {
            $seccionesAnio = $this->anioEscolarService->seccionesDelAnio((int) $anio['id']);
            $gradoNombre = collect($seccionesAnio)->firstWhere('grado_id', $gradoId)['grado']
                ?? ($grupos[0]['grado'] ?? "Grado #{$gradoId}");
            $alcanceEtiqueta = "{$gradoNombre} (todas las secciones)";
        }

        $situacionEtiqueta = match ($estadoEfectivo) {
            'matriculado' => 'Matriculados activos (en aula)',
            'salidas' => 'Trasladados y retirados',
            'trasladado' => 'Trasladados',
            'retirado' => 'Retirados',
            'vigentes' => 'Todos menos los anulados',
            'anulada' => 'Anuladas',
            'todas' => 'Todos los registros',
            default => 'Matriculados activos (en aula)',
        };

        $condicionEtiqueta = match ($tipoEfectivo) {
            'nuevo' => 'Nuevo ingresante',
            'ratificacion' => 'Continuador',
            'traslado' => 'Traslado externo',
            default => 'Todos los ingresos',
        };

        $partesFiltro = [$alcanceEtiqueta, $situacionEtiqueta];
        if ($tipoEfectivo !== 'todos') {
            $partesFiltro[] = "Condición: {$condicionEtiqueta}";
        }

        return [
            'anio' => $anio,
            'alcance_etiqueta' => $alcanceEtiqueta,
            'situacion_etiqueta' => $situacionEtiqueta,
            'condicion_etiqueta' => $condicionEtiqueta,
            'estado_filtro' => $estadoEfectivo,
            'tipo_filtro' => $tipoEfectivo,
            'filtro_etiqueta' => implode(' · ', $partesFiltro),
            'total_estudiantes' => $totalEstudiantes,
            'grupos' => $grupos,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listarEstudiantesPadron(array $filtros, int $anioContextoId, int $porPagina = 20): LengthAwarePaginator
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $estado = (string) ($filtros['estado'] ?? 'todos');

        $query = Estudiante::query()
            ->with([
                'apoderado',
                'matriculas' => fn ($q) => $q->where('estado', '<>', 'anulada')->orderByDesc('id'),
            ]);

        if ($estado === 'salidas') {
            $query->whereIn('estado', ['trasladado', 'retirado']);
        } elseif (in_array($estado, ['activo', 'trasladado', 'retirado'], true)) {
            $query->where('estado', $estado);
        }

        if ($buscar !== '') {
            $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $buscar).'%';
            $query->where(function ($q) use ($buscar, $patron) {
                $q->where('numero_documento', 'ilike', $buscar.'%')
                    ->orWhereRaw('codigo_siagie::text LIKE ?', [$buscar.'%'])
                    ->orWhere('apellido_paterno', 'ilike', $patron)
                    ->orWhere('apellido_materno', 'ilike', $patron)
                    ->orWhere('nombres', 'ilike', $patron)
                    ->orWhereRaw(
                        "(COALESCE(apellido_paterno, '') || ' ' || COALESCE(apellido_materno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
                        [$patron],
                    )
                    ->orWhereRaw(
                        "(COALESCE(apellido_paterno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
                        [$patron],
                    );
            });
        }

        $paginado = $query
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombres')
            ->paginate($porPagina)
            ->withQueryString();

        $seccionIds = collect($paginado->items())
            ->flatMap(fn (Estudiante $e) => $e->matriculas->pluck('seccion_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $mapaSecciones = $this->anioEscolarService->seccionesPorIds($seccionIds);

        return $paginado->through(fn (Estudiante $e) => $this->transformarFichaEstudiante($e, $mapaSecciones, $anioContextoId));
    }

    /**
     * @return array<string, mixed>
     */
    public function fichaCompleta(Estudiante $estudiante, int $anioContextoId): array
    {
        $estudiante->load([
            'apoderado',
            'matriculas' => fn ($q) => $q->orderByDesc('id'),
        ]);

        $seccionIds = $estudiante->matriculas
            ->pluck('seccion_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $mapaSecciones = $this->anioEscolarService->seccionesPorIds($seccionIds);

        return $this->transformarFichaEstudiante($estudiante, $mapaSecciones, $anioContextoId);
    }

    /**
     * @param  array<int, array<string, mixed>>  $mapaSecciones
     * @return array<string, mixed>
     */
    private function transformarMatricula(Matricula $m, array $mapaSecciones): array
    {
        $sec = $mapaSecciones[(int) $m->seccion_id] ?? null;
        $est = $m->estudiante;
        $apo = $est?->apoderado;

        return [
            'id' => (int) $m->id,
            'anio_escolar_id' => (int) $m->anio_escolar_id,
            'seccion_id' => (int) $m->seccion_id,
            'grado_id' => $sec ? (int) $sec['grado_id'] : null,
            'grado_numero' => $sec ? (int) $sec['grado_numero'] : null,
            'grado' => (string) ($sec['grado'] ?? ''),
            'letra' => (string) ($sec['letra'] ?? ''),
            'tipo' => (string) $m->tipo,
            'estado' => (string) $m->estado,
            'fecha_matricula' => $m->fecha_matricula?->toDateString(),
            'observacion' => $m->observacion,
            'motivo_anulacion' => $m->motivo_anulacion,
            'anulado_en' => $m->anulado_en?->toDateTimeString(),
            'estudiante' => [
                'id' => (int) ($est?->id ?? $m->estudiante_id),
                'nombre_completo' => $est?->nombreCompleto() ?? '',
                'apellido_paterno' => (string) ($est?->apellido_paterno ?? ''),
                'apellido_materno' => $est?->apellido_materno,
                'nombres' => (string) ($est?->nombres ?? ''),
                'tipo_documento' => $est?->tipo_documento,
                'numero_documento' => $est?->numero_documento,
                'codigo_siagie' => $est?->codigo_siagie,
                'direccion' => $est?->direccion,
                'estado' => (string) ($est?->estado ?? 'activo'),
                'fecha_salida' => $est?->fecha_salida?->toDateString(),
                'motivo_salida' => $est?->motivo_salida,
            ],
            'apoderado' => $apo ? [
                'id' => (int) $apo->id,
                'nombre_completo' => $apo->nombreCompleto(),
                'apellidos' => (string) $apo->apellidos,
                'nombres' => (string) $apo->nombres,
                'tipo_documento' => $apo->tipo_documento,
                'numero_documento' => $apo->numero_documento,
                'telefono' => $apo->telefono,
            ] : null,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $mapaSecciones
     * @return array<string, mixed>
     */
    private function transformarFichaEstudiante(Estudiante $e, array $mapaSecciones, int $anioContextoId): array
    {
        $apo = $e->apoderado;
        $historial = $e->matriculas->map(function (Matricula $m) use ($mapaSecciones) {
            $sec = $mapaSecciones[(int) $m->seccion_id] ?? null;

            return [
                'id' => (int) $m->id,
                'anio_escolar_id' => (int) $m->anio_escolar_id,
                'anio' => $sec['anio'] ?? null,
                'seccion_id' => (int) $m->seccion_id,
                'grado_id' => $sec['grado_id'] ?? null,
                'grado' => (string) ($sec['grado'] ?? ''),
                'letra' => (string) ($sec['letra'] ?? ''),
                'tipo' => (string) $m->tipo,
                'estado' => (string) $m->estado,
                'fecha_matricula' => $m->fecha_matricula?->toDateString(),
                'observacion' => $m->observacion,
                'motivo_anulacion' => $m->motivo_anulacion,
            ];
        })->values()->all();

        $matriculaContexto = collect($historial)
            ->first(fn (array $m) => (int) $m['anio_escolar_id'] === $anioContextoId && $m['estado'] !== 'anulada');

        return [
            'id' => (int) $e->id,
            'nombre_completo' => $e->nombreCompleto(),
            'apellido_paterno' => (string) $e->apellido_paterno,
            'apellido_materno' => $e->apellido_materno,
            'nombres' => (string) $e->nombres,
            'tipo_documento' => $e->tipo_documento,
            'numero_documento' => $e->numero_documento,
            'codigo_siagie' => $e->codigo_siagie,
            'direccion' => $e->direccion,
            'estado' => (string) $e->estado,
            'fecha_salida' => $e->fecha_salida?->toDateString(),
            'motivo_salida' => $e->motivo_salida,
            'apoderado' => $apo ? [
                'id' => (int) $apo->id,
                'nombre_completo' => $apo->nombreCompleto(),
                'apellidos' => (string) $apo->apellidos,
                'nombres' => (string) $apo->nombres,
                'tipo_documento' => $apo->tipo_documento,
                'numero_documento' => $apo->numero_documento,
                'telefono' => $apo->telefono,
            ] : null,
            'matricula_anio_actual' => $matriculaContexto,
            'historial_matriculas' => $historial,
        ];
    }
}

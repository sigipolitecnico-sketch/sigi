<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class ModulosFormativosService
{
    public const CODIGO_MODULAR = '0636019-0';

    public const INSTITUCION_EDUCATIVA = 'POLITECNICO RAFAEL SANTIAGO LOAYZA GUEVARA';

    public const MODALIDAD = 'Educación Básica Regular';

    public const NIVEL = 'Secundaria';

    public const TURNO = 'MAÑANA';

    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
    ) {}

    /**
     * Lista los modulos formativos de un taller en un anio escolar incluyendo el conteo organico
     * de estudiantes activos ('matriculado') en ese Taller + Grado.
     *
     * @return list<array<string, mixed>>
     */
    public function listarPorTallerYAnio(int $tallerId, int $anioEscolarId): array
    {
        if ($tallerId <= 0 || $anioEscolarId <= 0) {
            return [];
        }

        $grados = $this->anioEscolarService->gradosActivos();
        $mapaGrados = collect($grados)->keyBy('id');

        $modulos = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->get();

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('taller_id', $tallerId)
            ->get();

        $mapaMatriculas = $inscripciones->isEmpty()
            ? []
            : $this->estudiantesLookup->matriculasPorIds(
                $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all(),
            );

        $conteoActivosPorGrado = [];
        foreach ($inscripciones as $ins) {
            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;
            if ($mat === null || $mat['estado'] !== 'matriculado') {
                continue;
            }
            $gId = (int) $mat['grado_id'];
            $conteoActivosPorGrado[$gId] = ($conteoActivosPorGrado[$gId] ?? 0) + 1;
        }

        return $modulos
            ->map(function (ModuloFormativo $m) use ($mapaGrados, $conteoActivosPorGrado) {
                $grado = $mapaGrados->get((int) $m->grado_id);
                $gId = (int) $m->grado_id;

                return [
                    'id' => (int) $m->id,
                    'taller_id' => (int) $m->taller_id,
                    'grado_id' => $gId,
                    'grado_numero' => (int) ($grado['numero'] ?? 99),
                    'grado' => (string) ($grado['nombre'] ?? ''),
                    'nombre' => (string) $m->nombre,
                    'descripcion' => $m->descripcion,
                    'activo' => (bool) $m->activo,
                    'estudiantes_activos_count' => (int) ($conteoActivosPorGrado[$gId] ?? 0),
                ];
            })
            ->sortBy('grado_numero')
            ->values()
            ->all();
    }

    /**
     * Genera organicamente la nomina de estudiantes activos ('matriculado') que cursan
     * el Taller y Grado del Modulo Formativo seleccionado (excluyendo trasladados y retirados),
     * con la seccion como dato informativo, filtro por seccion y lista lista para exportar en PDF y Excel.
     *
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    public function construirNominaDeModulo(ModuloFormativo $modulo, array $filtros = []): array
    {
        $anioId = (int) $modulo->anio_escolar_id;
        $tallerId = (int) $modulo->taller_id;
        $gradoId = (int) $modulo->grado_id;

        $anio = $this->anioEscolarService->obtener($anioId) ?? $this->anioEscolarService->anioActivo();
        $taller = $this->talleresCatalogo->talleresPorIds([$tallerId])[$tallerId] ?? [
            'id' => $tallerId,
            'codigo' => 'TALL',
            'nombre' => 'Taller Técnico',
            'activo' => true,
        ];
        $gradoInfo = collect($this->anioEscolarService->gradosActivos())->firstWhere('id', $gradoId) ?? [
            'id' => $gradoId,
            'numero' => 0,
            'nombre' => 'Grado',
        ];

        $seccionesGrado = collect($this->anioEscolarService->seccionesDelAnio($anioId))
            ->where('grado_id', $gradoId)
            ->values()
            ->all();

        $seccionFiltro = isset($filtros['seccion_id']) && is_numeric($filtros['seccion_id']) ? (int) $filtros['seccion_id'] : 0;
        $buscar = mb_strtolower(trim((string) ($filtros['buscar'] ?? '')), 'UTF-8');

        $inscripciones = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioId)
            ->where('taller_id', $tallerId)
            ->get();

        $mapaMatriculas = $inscripciones->isEmpty()
            ? []
            : $this->estudiantesLookup->matriculasPorIds(
                $inscripciones->pluck('matricula_id')->map(fn ($id) => (int) $id)->all(),
            );

        $inscripcionesActivasGrado = $inscripciones->filter(function (InscripcionTaller $ins) use ($mapaMatriculas, $gradoId) {
            $mat = $mapaMatriculas[(int) $ins->matricula_id] ?? null;

            return $mat !== null
                && $mat['estado'] === 'matriculado'
                && (int) $mat['grado_id'] === $gradoId;
        })->values();

        $estudianteIds = $inscripcionesActivasGrado->pluck('estudiante_id')->map(fn ($id) => (int) $id)->unique()->values()->all();
        $mapaEstudiantes = $this->estudiantesLookup->estudiantes($estudianteIds);

        $especialidadUpper = mb_strtoupper(trim((string) $taller['nombre']), 'UTF-8');
        $denominacionModulo = trim((string) $modulo->nombre);

        $candidatos = [];
        foreach ($inscripcionesActivasGrado as $ins) {
            $mat = $mapaMatriculas[(int) $ins->matricula_id];
            $secId = (int) $mat['seccion_id'];
            if ($seccionFiltro > 0 && $secId !== $seccionFiltro) {
                continue;
            }

            $estId = (int) $ins->estudiante_id;
            $est = $mapaEstudiantes[$estId] ?? null;

            $apellidoPaterno = mb_strtoupper(trim((string) ($est['apellido_paterno'] ?? '')), 'UTF-8');
            $apellidoMaterno = mb_strtoupper(trim((string) ($est['apellido_materno'] ?? '')), 'UTF-8');
            $nombres = mb_strtoupper(trim((string) ($est['nombres'] ?? '')), 'UTF-8');
            $nombreCompleto = trim((string) ($est['nombre_completo'] ?? "Estudiante #{$estId}"));
            $tipoDoc = isset($est['tipo_documento']) && trim((string) $est['tipo_documento']) !== ''
                ? mb_strtoupper(trim((string) $est['tipo_documento']), 'UTF-8')
                : '';
            $numDoc = isset($est['numero_documento']) ? trim((string) $est['numero_documento']) : '';
            $codigoSiagie = isset($est['codigo_siagie']) ? trim((string) $est['codigo_siagie']) : '';

            if ($buscar !== '') {
                $coincide = str_contains(mb_strtolower($nombreCompleto, 'UTF-8'), $buscar)
                    || ($numDoc !== '' && str_contains(mb_strtolower($numDoc, 'UTF-8'), $buscar))
                    || ($codigoSiagie !== '' && str_contains(mb_strtolower($codigoSiagie, 'UTF-8'), $buscar))
                    || str_contains(mb_strtolower((string) $mat['seccion'], 'UTF-8'), $buscar);
                if (! $coincide) {
                    continue;
                }
            }

            $candidatos[] = [
                'matricula_id' => (int) $mat['matricula_id'],
                'estudiante_id' => $estId,
                'seccion_id' => $secId,
                'grado_id' => $gradoId,
                'grado_numero' => (int) $mat['grado_numero'],
                'grado' => (string) $mat['grado'],
                'seccion' => (string) $mat['seccion'],
                'tipo_documento' => $tipoDoc,
                'numero_documento' => $numDoc,
                'codigo_siagie' => $codigoSiagie,
                'apellido_paterno' => $apellidoPaterno,
                'apellido_materno' => $apellidoMaterno,
                'nombres' => $nombres,
                'nombre_completo' => $nombreCompleto,
                'estado_raw' => 'matriculado',
                'estado_matricula' => 'DEFINITIVA',
                'taller_id' => $tallerId,
                'especialidad_ocupacional' => $especialidadUpper,
                'modulo_formativo' => $denominacionModulo,
            ];
        }

        $estudiantesOrdenados = collect($candidatos)
            ->sortBy(fn (array $f) => sprintf(
                '%s|%s|%s|%08d',
                $this->claveOrdenEspanol($f['apellido_paterno']),
                $this->claveOrdenEspanol($f['apellido_materno']),
                $this->claveOrdenEspanol($f['nombres']),
                $f['estudiante_id'],
            ))
            ->values()
            ->map(function (array $f, int $idx) {
                $f['item'] = $idx + 1;

                return $f;
            })
            ->all();

        $gruposPorSeccion = collect($estudiantesOrdenados)
            ->groupBy('seccion_id')
            ->map(function ($items, $secId) {
                $primero = $items->first();
                $reEnumerados = $items->values()->map(function (array $f, int $idx) {
                    $f['item'] = $idx + 1;

                    return $f;
                })->all();

                return [
                    'seccion_id' => (int) $secId,
                    'grado_id' => (int) ($primero['grado_id'] ?? 0),
                    'grado_numero' => (int) ($primero['grado_numero'] ?? 99),
                    'grado' => (string) ($primero['grado'] ?? ''),
                    'letra' => (string) ($primero['seccion'] ?? ''),
                    'estudiantes' => $reEnumerados,
                ];
            })
            ->sortBy('letra')
            ->values()
            ->all();

        $seccionSeleccionadaInfo = $seccionFiltro > 0
            ? collect($seccionesGrado)->firstWhere('id', $seccionFiltro)
            : null;

        return [
            'modulo' => [
                'id' => (int) $modulo->id,
                'taller_id' => $tallerId,
                'taller_codigo' => (string) $taller['codigo'],
                'taller_nombre' => (string) $taller['nombre'],
                'grado_id' => $gradoId,
                'grado_numero' => (int) $gradoInfo['numero'],
                'grado' => (string) $gradoInfo['nombre'],
                'nombre' => $denominacionModulo,
                'descripcion' => $modulo->descripcion,
                'activo' => (bool) $modulo->activo,
            ],
            'secciones_grado' => $seccionesGrado,
            'estudiantes' => $estudiantesOrdenados,
            // Payload compatible con NominaEspecialidadExport y NominaEspecialidadReport
            'nomina_exportable' => [
                'titulo' => sprintf(
                    'Nómina de Módulo Formativo · %s de %s - %d',
                    $gradoInfo['nombre'],
                    $taller['nombre'],
                    (int) ($anio['anio'] ?? date('Y')),
                ),
                'emitido_en' => now()->format('d/m/Y H:i'),
                'anio' => $anio,
                'institucion' => [
                    'codigo_modular' => self::CODIGO_MODULAR,
                    'nombre' => self::INSTITUCION_EDUCATIVA,
                    'modalidad' => self::MODALIDAD,
                    'nivel' => self::NIVEL,
                    'turno' => self::TURNO,
                ],
                'filtros_etiqueta' => [
                    'grado' => (string) $gradoInfo['nombre'],
                    'seccion' => $seccionSeleccionadaInfo ? (string) $seccionSeleccionadaInfo['letra'] : 'TODAS',
                    'taller' => "{$especialidadUpper} — {$denominacionModulo}",
                    'es_seccion_unica' => $seccionSeleccionadaInfo !== null,
                ],
                'totales' => [
                    'estudiantes' => count($estudiantesOrdenados),
                    'definitivas' => count($estudiantesOrdenados),
                    'trasladados_retirados' => 0,
                    'con_taller' => count($estudiantesOrdenados),
                    'sin_taller' => 0,
                ],
                'grupos' => $gruposPorSeccion,
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): ModuloFormativo
    {
        $anioId = (int) ($datos['anio_escolar_id'] ?? 0);
        $tallerId = (int) ($datos['taller_id'] ?? 0);
        $gradoId = (int) ($datos['grado_id'] ?? 0);
        $nombre = (string) preg_replace('/\s+/u', ' ', trim((string) ($datos['nombre'] ?? '')));
        $descripcion = isset($datos['descripcion']) && trim((string) $datos['descripcion']) !== ''
            ? trim((string) $datos['descripcion'])
            : null;

        $this->validarContexto($anioId, $tallerId, $gradoId);

        if ($nombre === '') {
            throw ValidationException::withMessages([
                'nombre' => 'El nombre del módulo formativo es obligatorio.',
            ]);
        }

        $duplicado = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioId)
            ->where('taller_id', $tallerId)
            ->where('grado_id', $gradoId)
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages([
                'grado_id' => 'Ya existe un módulo formativo registrado para este taller y grado en el año seleccionado.',
            ]);
        }

        return DB::transaction(fn () => ModuloFormativo::create([
            'anio_escolar_id' => $anioId,
            'taller_id' => $tallerId,
            'grado_id' => $gradoId,
            'nombre' => $nombre,
            'descripcion' => $descripcion,
            'activo' => array_key_exists('activo', $datos) ? (bool) $datos['activo'] : true,
        ]));
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(ModuloFormativo $modulo, array $datos): ModuloFormativo
    {
        $anioId = (int) $modulo->anio_escolar_id;
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden modificar módulos formativos en un año escolar cerrado.',
            ]);
        }

        $gradoId = isset($datos['grado_id']) ? (int) $datos['grado_id'] : (int) $modulo->grado_id;
        $nombre = isset($datos['nombre'])
            ? (string) preg_replace('/\s+/u', ' ', trim((string) $datos['nombre']))
            : (string) $modulo->nombre;
        $descripcion = array_key_exists('descripcion', $datos)
            ? (trim((string) ($datos['descripcion'] ?? '')) !== '' ? trim((string) $datos['descripcion']) : null)
            : $modulo->descripcion;
        $activo = array_key_exists('activo', $datos) ? (bool) $datos['activo'] : (bool) $modulo->activo;

        $this->validarGrado($gradoId);

        if ($nombre === '') {
            throw ValidationException::withMessages([
                'nombre' => 'El nombre del módulo formativo es obligatorio.',
            ]);
        }

        $duplicado = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioId)
            ->where('taller_id', (int) $modulo->taller_id)
            ->where('grado_id', $gradoId)
            ->whereKeyNot($modulo->id)
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages([
                'grado_id' => 'Ya existe otro módulo formativo en este taller para el grado seleccionado.',
            ]);
        }

        return DB::transaction(function () use ($modulo, $gradoId, $nombre, $descripcion, $activo) {
            $modulo->fill([
                'grado_id' => $gradoId,
                'nombre' => $nombre,
                'descripcion' => $descripcion,
                'activo' => $activo,
            ]);
            $modulo->save();

            return $modulo->fresh();
        });
    }

    private function validarContexto(int $anioEscolarId, int $tallerId, int $gradoId): void
    {
        if ($this->anioEscolarService->obtener($anioEscolarId) === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar indicado no existe.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden gestionar módulos formativos en un año escolar cerrado.',
            ]);
        }

        $talleresActivos = collect($this->talleresCatalogo->talleresActivos())->keyBy('id');
        if (! $talleresActivos->has($tallerId)) {
            throw ValidationException::withMessages([
                'taller_id' => 'Seleccione un taller técnico activo válido.',
            ]);
        }

        $this->validarGrado($gradoId);
    }

    private function validarGrado(int $gradoId): void
    {
        $gradosActivos = collect($this->anioEscolarService->gradosActivos())->keyBy('id');
        if (! $gradosActivos->has($gradoId)) {
            throw ValidationException::withMessages([
                'grado_id' => 'Seleccione un grado activo válido (1ro a 5to).',
            ]);
        }
    }

    private function claveOrdenEspanol(string $texto): string
    {
        $min = mb_strtolower($texto, 'UTF-8');

        return strtr($min, [
            'á' => 'a', 'à' => 'a', 'ä' => 'a', 'â' => 'a',
            'é' => 'e', 'è' => 'e', 'ë' => 'e', 'ê' => 'e',
            'í' => 'i', 'ì' => 'i', 'ï' => 'i', 'î' => 'i',
            'ó' => 'o', 'ò' => 'o', 'ö' => 'o', 'ô' => 'o',
            'ú' => 'u', 'ù' => 'u', 'ü' => 'u', 'û' => 'u',
            'ñ' => 'n~',
        ]);
    }
}

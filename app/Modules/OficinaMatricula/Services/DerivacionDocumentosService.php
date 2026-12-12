<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Support\ValidadorIdentificacion;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class DerivacionDocumentosService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly PersonalLookupService $personalLookup,
    ) {}

    /**
     * @param  array<string, mixed>  $filtros
     */
    public function listar(int $anioEscolarId, array $filtros, int $porPagina = 20): LengthAwarePaginator
    {
        $paginado = $this->construirConsulta($anioEscolarId, $filtros)
            ->orderByDesc('numero')
            ->paginate($porPagina)
            ->withQueryString();

        $personalIds = collect($paginado->items())
            ->pluck('interesado_personal_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $mapaPersonal = $this->personalLookup->obtenerPorIds($personalIds);

        return $paginado->through(fn (DerivacionDocumento $d) => $this->transformar($d, $mapaPersonal));
    }

    /**
     * Construye los datos filtrados y ordenados por correlativo para exportar en PDF (cargo fisico) y Excel.
     *
     * @param  array<string, mixed>  $filtros
     * @return array{
     *   anio: array{id:int, anio:int, estado:string},
     *   estado_filtro: string,
     *   estado_etiqueta: string,
     *   fecha_desde: ?string,
     *   fecha_hasta: ?string,
     *   rango_fechas_etiqueta: string,
     *   buscar: ?string,
     *   filtro_etiqueta: string,
     *   total_registros: int,
     *   items: list<array<string, mixed>>
     * }
     */
    public function paraExportar(int $anioEscolarId, array $filtros): array
    {
        $anio = $this->anioEscolarService->obtener($anioEscolarId)
            ?? $this->anioEscolarService->anioActivo();

        $anioId = (int) ($anio['id'] ?? 0);
        $estado = $this->normalizarEstado((string) ($filtros['estado'] ?? 'vigentes'));
        $fechaDesde = $this->normalizarFecha($filtros['fecha_desde'] ?? null);
        $fechaHasta = $this->normalizarFecha($filtros['fecha_hasta'] ?? null);
        $buscar = trim((string) ($filtros['buscar'] ?? ''));

        $registros = $this->construirConsulta($anioId, $filtros)
            ->orderBy('numero')
            ->get();

        $personalIds = $registros
            ->pluck('interesado_personal_id')
            ->filter()
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $mapaPersonal = $this->personalLookup->obtenerPorIds($personalIds);
        $items = $registros
            ->map(fn (DerivacionDocumento $d) => $this->transformar($d, $mapaPersonal))
            ->values()
            ->all();

        $estadoEtiqueta = match ($estado) {
            'derivados' => 'Solo derivados / despachados',
            'pendientes_derivar' => 'Pendientes de derivar',
            'anuladas' => 'Solo anulados',
            'todas' => 'Todo el libro anual',
            default => 'Todos los vigentes (sin anulados)',
        };

        if ($fechaDesde !== null && $fechaHasta !== null) {
            $rangoFechasEtiqueta = "Del {$fechaDesde} al {$fechaHasta}";
        } elseif ($fechaDesde !== null) {
            $rangoFechasEtiqueta = "Desde {$fechaDesde}";
        } elseif ($fechaHasta !== null) {
            $rangoFechasEtiqueta = "Hasta {$fechaHasta}";
        } else {
            $rangoFechasEtiqueta = 'Todo el año escolar';
        }

        $partesFiltro = [$estadoEtiqueta];
        if ($fechaDesde !== null || $fechaHasta !== null) {
            $partesFiltro[] = "Ingreso: {$rangoFechasEtiqueta}";
        }
        if ($buscar !== '') {
            $partesFiltro[] = "Búsqueda: «{$buscar}»";
        }

        return [
            'anio' => $anio,
            'estado_filtro' => $estado,
            'estado_etiqueta' => $estadoEtiqueta,
            'fecha_desde' => $fechaDesde,
            'fecha_hasta' => $fechaHasta,
            'rango_fechas_etiqueta' => $rangoFechasEtiqueta,
            'buscar' => $buscar !== '' ? $buscar : null,
            'filtro_etiqueta' => implode(' · ', $partesFiltro),
            'total_registros' => count($items),
            'items' => $items,
        ];
    }

    /**
     * @param  array<string, mixed>  $filtros
     */
    private function construirConsulta(int $anioEscolarId, array $filtros): Builder
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $estado = $this->normalizarEstado((string) ($filtros['estado'] ?? 'vigentes'));
        $fechaDesde = $this->normalizarFecha($filtros['fecha_desde'] ?? null);
        $fechaHasta = $this->normalizarFecha($filtros['fecha_hasta'] ?? null);

        $query = DerivacionDocumento::query()
            ->with('interesadoApoderado')
            ->where('anio_escolar_id', $anioEscolarId);

        if ($estado === 'vigentes') {
            $query->whereNull('anulado_en');
        } elseif ($estado === 'derivados') {
            $query->whereNull('anulado_en')
                ->whereNotNull('destino')
                ->where('destino', '<>', '')
                ->whereNotNull('fecha_derivacion');
        } elseif ($estado === 'anuladas') {
            $query->whereNotNull('anulado_en');
        } elseif ($estado === 'pendientes_derivar') {
            $query->whereNull('anulado_en')
                ->where(function ($q) {
                    $q->whereNull('destino')
                        ->orWhere('destino', '')
                        ->orWhereNull('fecha_derivacion');
                });
        }

        if ($fechaDesde !== null) {
            $query->whereDate('fecha_ingreso', '>=', $fechaDesde);
        }

        if ($fechaHasta !== null) {
            $query->whereDate('fecha_ingreso', '<=', $fechaHasta);
        }

        if ($buscar !== '') {
            $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $buscar).'%';
            $personalCoincidenteIds = collect($this->personalLookup->buscar($buscar, false))
                ->pluck('id')
                ->map(fn ($id) => (int) $id)
                ->all();

            $query->where(function ($q) use ($buscar, $patron, $personalCoincidenteIds) {
                if (ctype_digit($buscar)) {
                    $q->orWhere('numero', (int) $buscar);
                }
                $q->orWhere('documento', 'ilike', $patron)
                    ->orWhere('tipo_documento', 'ilike', $patron)
                    ->orWhere('asunto', 'ilike', $patron)
                    ->orWhere('destino', 'ilike', $patron)
                    ->orWhere('interesado_texto', 'ilike', $patron)
                    ->orWhereHas('interesadoApoderado', function ($qa) use ($patron, $buscar) {
                        $qa->where('apellidos', 'ilike', $patron)
                            ->orWhere('nombres', 'ilike', $patron)
                            ->orWhere('numero_documento', 'ilike', $buscar.'%');
                    });

                if ($personalCoincidenteIds !== []) {
                    $q->orWhereIn('interesado_personal_id', $personalCoincidenteIds);
                }
            });
        }

        return $query;
    }

    private function normalizarEstado(string $estado): string
    {
        return in_array($estado, ['vigentes', 'derivados', 'pendientes_derivar', 'anuladas', 'todas'], true)
            ? $estado
            : 'vigentes';
    }

    private function normalizarFecha(mixed $valor): ?string
    {
        if (! is_string($valor)) {
            return null;
        }
        $limpia = trim($valor);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $limpia) === 1 ? $limpia : null;
    }

    /**
     * @return array{total_vigentes:int, derivados:int, pendientes_derivar:int, anulados:int}
     */
    public function metricasDelAnio(int $anioEscolarId): array
    {
        if ($anioEscolarId <= 0) {
            return [
                'total_vigentes' => 0,
                'derivados' => 0,
                'pendientes_derivar' => 0,
                'anulados' => 0,
            ];
        }

        $base = DerivacionDocumento::query()->where('anio_escolar_id', $anioEscolarId);

        return [
            'total_vigentes' => (clone $base)->whereNull('anulado_en')->count(),
            'derivados' => (clone $base)->whereNull('anulado_en')->whereNotNull('destino')->whereNotNull('fecha_derivacion')->count(),
            'pendientes_derivar' => (clone $base)->whereNull('anulado_en')->where(fn ($q) => $q->whereNull('destino')->orWhereNull('fecha_derivacion'))->count(),
            'anulados' => (clone $base)->whereNotNull('anulado_en')->count(),
        ];
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function registrar(array $datos): DerivacionDocumento
    {
        $anioId = (int) ($datos['anio_escolar_id'] ?? 0);
        $anio = $this->anioEscolarService->obtener($anioId);
        if ($anio === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden registrar derivaciones en un año escolar cerrado.',
            ]);
        }

        $interesado = $this->resolverColumnasInteresado($datos);
        $atributosComunes = $this->extraerCamposDocumento($datos);

        return DB::transaction(function () use ($anioId, $interesado, $atributosComunes) {
            $ultimoNumero = DerivacionDocumento::query()
                ->where('anio_escolar_id', $anioId)
                ->orderByDesc('numero')
                ->lockForUpdate()
                ->value('numero');

            $siguienteNumero = ((int) ($ultimoNumero ?? 0)) + 1;

            return DerivacionDocumento::create([
                'anio_escolar_id' => $anioId,
                'numero' => $siguienteNumero,
                ...$interesado,
                ...$atributosComunes,
            ]);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(DerivacionDocumento $derivacion, array $datos): DerivacionDocumento
    {
        if ($this->anioEscolarService->estaCerrado((int) $derivacion->anio_escolar_id)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se puede editar una derivación en un año escolar cerrado.',
            ]);
        }

        if ($derivacion->estaAnulada()) {
            throw ValidationException::withMessages([
                'derivacion' => 'No se puede editar un registro de derivación anulado.',
            ]);
        }

        $interesado = $this->resolverColumnasInteresado($datos, (int) ($derivacion->interesado_personal_id ?? 0));
        $atributosComunes = $this->extraerCamposDocumento($datos);

        return DB::transaction(function () use ($derivacion, $interesado, $atributosComunes) {
            $derivacion->fill([
                ...$interesado,
                ...$atributosComunes,
            ]);
            $derivacion->save();

            return $derivacion->fresh('interesadoApoderado');
        });
    }

    public function anular(DerivacionDocumento $derivacion, string $motivo, int $usuarioId): DerivacionDocumento
    {
        if ($this->anioEscolarService->estaCerrado((int) $derivacion->anio_escolar_id)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se puede anular una derivación en un año escolar cerrado.',
            ]);
        }

        if ($derivacion->estaAnulada()) {
            throw ValidationException::withMessages([
                'derivacion' => 'Este registro de derivación ya se encuentra anulado.',
            ]);
        }

        $motivoLimpio = trim($motivo);
        if ($motivoLimpio === '') {
            throw ValidationException::withMessages([
                'motivo' => 'El motivo de anulación es obligatorio.',
            ]);
        }

        return DB::transaction(function () use ($derivacion, $motivoLimpio, $usuarioId) {
            $derivacion->fill([
                'anulado_por' => $usuarioId > 0 ? $usuarioId : null,
                'anulado_en' => now(),
                'motivo_anulacion' => $motivoLimpio,
            ]);
            $derivacion->save();

            AuditoriaService::registrar(
                'anular_derivacion_documento',
                $derivacion,
                ['anulado_en' => null],
                [
                    'numero' => (int) $derivacion->numero,
                    'anulado_por' => $usuarioId > 0 ? $usuarioId : null,
                ],
                $motivoLimpio,
            );

            return $derivacion->fresh();
        });
    }

    /**
     * Valida y garantiza que exista EXACTAMENTE UN interesado (personal | apoderado | texto).
     *
     * @param  array<string, mixed>  $datos
     * @return array{interesado_personal_id:?int, interesado_apoderado_id:?int, interesado_texto:?string}
     */
    private function resolverColumnasInteresado(array $datos, int $personalActualId = 0): array
    {
        $modo = (string) ($datos['interesado_modo'] ?? '');

        $personalId = isset($datos['interesado_personal_id']) && is_numeric($datos['interesado_personal_id'])
            ? (int) $datos['interesado_personal_id']
            : 0;
        $apoderadoId = isset($datos['interesado_apoderado_id']) && is_numeric($datos['interesado_apoderado_id'])
            ? (int) $datos['interesado_apoderado_id']
            : 0;
        $texto = ValidadorIdentificacion::limpiarTexto($datos['interesado_texto'] ?? null);

        // Si no se envio interesado_modo explicito (por ejemplo en llamadas directas de tests), lo deduce verificando exclusividad.
        if ($modo === '') {
            $presentes = ($personalId > 0 ? 1 : 0) + ($apoderadoId > 0 ? 1 : 0) + ($texto !== null ? 1 : 0);
            if ($presentes !== 1) {
                throw ValidationException::withMessages([
                    'interesado_modo' => 'Debe seleccionar exactamente un interesado: personal de la institución, apoderado o texto libre.',
                ]);
            }

            $modo = match (true) {
                $personalId > 0 => 'personal',
                $apoderadoId > 0 => 'apoderado',
                default => 'texto',
            };
        }

        if ($modo === 'personal') {
            if ($personalId <= 0 || ! $this->personalLookup->existe($personalId)) {
                throw ValidationException::withMessages([
                    'interesado_personal_id' => 'Seleccione una ficha válida del padrón de Personal.',
                ]);
            }

            // Personal inactivo no se elige como interesado (salvo que ya lo fuera en esta derivación).
            if ($personalId !== $personalActualId && ! $this->personalLookup->estaActivo($personalId)) {
                throw ValidationException::withMessages([
                    'interesado_personal_id' => 'Esa persona está inactiva en Gestión de Personal; elija otra o escriba el nombre en texto.',
                ]);
            }

            return [
                'interesado_personal_id' => $personalId,
                'interesado_apoderado_id' => null,
                'interesado_texto' => null,
            ];
        }

        if ($modo === 'apoderado') {
            if ($apoderadoId <= 0 || ! Apoderado::query()->whereKey($apoderadoId)->exists()) {
                throw ValidationException::withMessages([
                    'interesado_apoderado_id' => 'Seleccione un apoderado registrado válido.',
                ]);
            }

            return [
                'interesado_personal_id' => null,
                'interesado_apoderado_id' => $apoderadoId,
                'interesado_texto' => null,
            ];
        }

        if ($modo === 'texto') {
            if ($texto === null) {
                throw ValidationException::withMessages([
                    'interesado_texto' => 'Ingrese el nombre o entidad del interesado.',
                ]);
            }

            return [
                'interesado_personal_id' => null,
                'interesado_apoderado_id' => null,
                'interesado_texto' => $texto,
            ];
        }

        throw ValidationException::withMessages([
            'interesado_modo' => 'Tipo de interesado inválido. Use personal, apoderado o texto.',
        ]);
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function extraerCamposDocumento(array $datos): array
    {
        $fechaIngreso = ValidadorIdentificacion::limpiarTexto($datos['fecha_ingreso'] ?? null);
        $documento = ValidadorIdentificacion::limpiarTexto($datos['documento'] ?? null);
        $tipoDocumento = ValidadorIdentificacion::limpiarTexto($datos['tipo_documento'] ?? null);
        $asunto = ValidadorIdentificacion::limpiarTexto($datos['asunto'] ?? null);
        $destino = ValidadorIdentificacion::limpiarTexto($datos['destino'] ?? null);
        $fechaDerivacion = ValidadorIdentificacion::limpiarTexto($datos['fecha_derivacion'] ?? null);
        $observacion = ValidadorIdentificacion::limpiarTexto($datos['observacion'] ?? null);

        if ($fechaIngreso === null) {
            throw ValidationException::withMessages(['fecha_ingreso' => 'La fecha de ingreso es obligatoria.']);
        }
        if ($documento === null) {
            throw ValidationException::withMessages(['documento' => 'La referencia del documento es obligatoria.']);
        }
        if ($tipoDocumento === null) {
            throw ValidationException::withMessages(['tipo_documento' => 'El tipo de documento es obligatorio.']);
        }
        if ($asunto === null) {
            throw ValidationException::withMessages(['asunto' => 'El asunto del documento es obligatorio.']);
        }
        if ($fechaDerivacion !== null && $fechaDerivacion < $fechaIngreso) {
            throw ValidationException::withMessages([
                'fecha_derivacion' => 'La fecha de derivación no puede ser anterior a la fecha de ingreso.',
            ]);
        }

        return [
            'fecha_ingreso' => $fechaIngreso,
            'documento' => $documento,
            'tipo_documento' => $tipoDocumento,
            'asunto' => $asunto,
            'destino' => $destino,
            'fecha_derivacion' => $fechaDerivacion,
            'observacion' => $observacion,
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $mapaPersonal
     * @return array<string, mixed>
     */
    private function transformar(DerivacionDocumento $d, array $mapaPersonal): array
    {
        if ($d->interesado_personal_id !== null) {
            $ficha = $mapaPersonal[(int) $d->interesado_personal_id] ?? null;
            $modo = 'personal';
            $etiqueta = $ficha['nombre_completo'] ?? "Personal #{$d->interesado_personal_id}";
            $detalle = $ficha['cargo'] ?? ($ficha['dni'] ? "DNI {$ficha['dni']}" : 'Personal institucional');
        } elseif ($d->interesado_apoderado_id !== null) {
            $apo = $d->interesadoApoderado;
            $modo = 'apoderado';
            $etiqueta = $apo?->nombreCompleto() ?? "Apoderado #{$d->interesado_apoderado_id}";
            $detalle = $apo?->numero_documento
                ? strtoupper((string) $apo->tipo_documento).' '.$apo->numero_documento
                : 'Apoderado registrado';
        } else {
            $modo = 'texto';
            $etiqueta = (string) ($d->interesado_texto ?? '');
            $detalle = 'Externo / Texto libre';
        }

        return [
            'id' => (int) $d->id,
            'anio_escolar_id' => (int) $d->anio_escolar_id,
            'numero' => (int) $d->numero,
            'correlativo' => str_pad((string) $d->numero, 4, '0', STR_PAD_LEFT),
            'fecha_ingreso' => $d->fecha_ingreso?->toDateString(),
            'documento' => (string) $d->documento,
            'interesado_modo' => $modo,
            'interesado_personal_id' => $d->interesado_personal_id ? (int) $d->interesado_personal_id : null,
            'interesado_apoderado_id' => $d->interesado_apoderado_id ? (int) $d->interesado_apoderado_id : null,
            'interesado_texto' => $d->interesado_texto,
            'interesado_nombre' => $etiqueta,
            'interesado_detalle' => $detalle,
            'tipo_documento' => (string) $d->tipo_documento,
            'asunto' => (string) $d->asunto,
            'destino' => $d->destino,
            'fecha_derivacion' => $d->fecha_derivacion?->toDateString(),
            'observacion' => $d->observacion,
            'anulada' => $d->estaAnulada(),
            'anulado_en' => $d->anulado_en?->toDateTimeString(),
            'motivo_anulacion' => $d->motivo_anulacion,
        ];
    }
}

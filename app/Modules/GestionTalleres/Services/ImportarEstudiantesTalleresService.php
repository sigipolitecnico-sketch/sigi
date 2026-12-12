<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Imports\EstudiantesTalleresExcelImport;
use App\Modules\GestionTalleres\Models\CambioTaller;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Support\EspecialidadesSiagie;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\OficinaMatricula\Contracts\SincronizacionMatriculaTalleresService;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

final class ImportarEstudiantesTalleresService
{
    private const SESSION_KEY = 'talleres.importaciones_estudiantes';

    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly EstudiantesLookupService $estudiantesLookup,
        private readonly SincronizacionMatriculaTalleresService $sincronizacionOficina,
        private readonly GenerarPagosTallerService $generarPagos,
    ) {}

    /**
     * Previsualiza el archivo Excel/CSV de Subdireccion de Talleres (reporte oficial SIAGIE
     * "Estudiantes por grado, sección y especialidad ocupacional" o plantilla propia SIGI).
     *
     * @return array<string, mixed>
     */
    public function previsualizar(
        UploadedFile $archivo,
        int $anioEscolarId,
        ?int $seccionDefectoId = null,
    ): array {
        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden importar estudiantes en un año escolar cerrado.',
            ]);
        }

        $seccionesActivas = $this->anioEscolarService->seccionesDelAnio($anioEscolarId);
        if ($seccionesActivas === []) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no tiene secciones activas configuradas.',
            ]);
        }

        $mapaSeccionPorId = collect($seccionesActivas)->keyBy('id');
        if ($seccionDefectoId !== null && $seccionDefectoId > 0 && ! $mapaSeccionPorId->has($seccionDefectoId)) {
            throw ValidationException::withMessages([
                'seccion_defecto_id' => 'La sección por defecto seleccionada no pertenece al año activo.',
            ]);
        }

        $lector = new EstudiantesTalleresExcelImport;
        Excel::import($lector, $archivo);

        $filasCrudas = $lector->filas();
        $gradoEncabezado = $this->limpiarTexto($lector->gradoDetectado());
        $seccionEncabezado = $this->limpiarTexto($lector->seccionDetectada());

        $talleresActivos = $this->talleresCatalogo->talleresActivos();
        $mapaTalleresPorId = collect($talleresActivos)->keyBy('id');

        $inscripcionesDelAnio = InscripcionTaller::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->get()
            ->keyBy('estudiante_id');

        $matriculasDelAnio = collect($this->estudiantesLookup->matriculasNoAnuladasDelAnio($anioEscolarId))
            ->keyBy('estudiante_id');

        $docsVistos = [];
        $siagiesVistos = [];
        $filasEvaluadas = [];

        $validas = 0;
        $conErrores = 0;
        $nuevasAsignaciones = 0;
        $cambiosTaller = 0;
        $salidasSincronizadas = 0;

        $defectoElegido = $seccionDefectoId !== null && $seccionDefectoId > 0
            ? $mapaSeccionPorId->get($seccionDefectoId)
            : null;

        foreach ($filasCrudas as $entrada) {
            $numFila = (int) $entrada['fila'];
            $valores = $entrada['valores'];
            $errores = [];

            $apellidoPaterno = $this->limpiarTexto($this->extraerValor($valores, ['apellido_paterno', 'paterno', 'primer_apellido', 'ap_paterno']));
            $apellidoMaterno = $this->limpiarTexto($this->extraerValor($valores, ['apellido_materno', 'materno', 'segundo_apellido', 'ap_materno']));
            $nombres = $this->limpiarTexto($this->extraerValor($valores, ['nombres', 'nombre']));

            $tipoDocRaw = $this->limpiarTexto($this->extraerValor($valores, ['tipo_documento', 'tipo_de_documento', 'tipo_doc', 'tip_doc']));
            $numDocRaw = $this->limpiarCodigo($this->extraerValor($valores, ['numero_documento', 'numero_de_documento', 'nro_documento', 'dni', 'documento']));

            if ($tipoDocRaw === null && $numDocRaw !== null) {
                $tipoDocRaw = preg_match('/^[0-9]{8}$/', $numDocRaw) === 1 ? 'dni' : 'otro';
            }

            [$tipoDoc, $numDoc, $errDoc] = $this->normalizarDocumento($tipoDocRaw, $numDocRaw);
            foreach ($errDoc as $eDoc) {
                $errores[] = $eDoc;
            }

            $siagieRaw = $this->extraerValor($valores, [
                'codigo_siagie',
                'codigo_del_estudiante',
                'cod_estudiante',
                'codigo_modular_estudiante',
                'siagie',
            ]);
            [$codigoSiagie, $errSiagie] = $this->normalizarSiagie($siagieRaw);
            if ($errSiagie !== null) {
                $errores[] = $errSiagie;
            }

            if ($apellidoPaterno === null) {
                $errores[] = 'El apellido paterno es obligatorio.';
            } elseif (mb_strlen($apellidoPaterno) > 60) {
                $errores[] = 'El apellido paterno supera los 60 caracteres.';
            }

            if ($apellidoMaterno !== null && mb_strlen($apellidoMaterno) > 60) {
                $errores[] = 'El apellido materno supera los 60 caracteres.';
            }

            if ($nombres === null) {
                $errores[] = 'Los nombres son obligatorios.';
            } elseif (mb_strlen($nombres) > 100) {
                $errores[] = 'Los nombres superan los 100 caracteres.';
            }

            if ($numDoc !== null) {
                if (isset($docsVistos[$numDoc])) {
                    $errores[] = "Número de documento duplicado en el archivo (repetido con fila {$docsVistos[$numDoc]}).";
                } else {
                    $docsVistos[$numDoc] = $numFila;
                }
            }

            if ($codigoSiagie !== null) {
                if (isset($siagiesVistos[$codigoSiagie])) {
                    $errores[] = "Código SIAGIE duplicado en el archivo (repetido con fila {$siagiesVistos[$codigoSiagie]}).";
                } else {
                    $siagiesVistos[$codigoSiagie] = $numFila;
                }
            }

            $gradoRaw = $this->limpiarTexto($this->extraerValor($valores, ['grado', 'nro_grado', 'grado_estudio']));
            $letraRaw = $this->limpiarTexto($this->extraerValor($valores, ['seccion', 'letra', 'sec']));

            [$seccionResuelta, $errSeccion] = $this->resolverSeccion(
                gradoRaw: $gradoRaw,
                letraRaw: $letraRaw,
                seccionesActivas: $seccionesActivas,
                defecto: $defectoElegido,
                gradoEncabezado: $gradoEncabezado,
                seccionEncabezado: $seccionEncabezado,
            );
            if ($errSeccion !== null) {
                $errores[] = $errSeccion;
            }

            $estadoMatRaw = $this->limpiarTexto($this->extraerValor($valores, ['estado_de_matricula', 'estado_matricula', 'situacion']));
            $estadoMatricula = $this->resolverEstadoMatricula($estadoMatRaw);
            if ($estadoMatricula === null) {
                $errores[] = "Estado de matrícula inválido ('{$estadoMatRaw}'). Use DEFINITIVA, TRASLADADO o RETIRADO.";
                $estadoMatricula = 'matriculado';
            }

            $especialidadRaw = $this->limpiarTexto($this->extraerValor($valores, [
                'especialidad_ocupacional',
                'especialidad_ocupacional_taller',
                'especialidad',
                'taller',
                'taller_tecnico',
            ]));
            $moduloFormativo = $this->limpiarTexto($this->extraerValor($valores, ['modulo_formativo', 'modulo', 'nombre_modulo']));

            $tallerResuelto = $especialidadRaw !== null
                ? $this->buscarTallerActivo($especialidadRaw, $talleresActivos)
                : null;

            if ($especialidadRaw !== null && $tallerResuelto === null) {
                $errores[] = "El taller / especialidad '{$especialidadRaw}' no coincide con ningún taller técnico activo en el catálogo.";
            }

            // Definitivos sin taller/especialidad se aceptan: quedan en Asignación inicial (misma regla que sigi:carga-inicial).

            $busquedaOficina = $this->sincronizacionOficina->buscarCoincidenciaParaImportacion(
                codigoSiagie: $codigoSiagie,
                numeroDocumento: $numDoc,
                apellidoPaterno: $apellidoPaterno,
                apellidoMaterno: $apellidoMaterno,
                nombres: $nombres,
                anioEscolarId: $anioEscolarId,
            );
            if ($busquedaOficina['error_colision'] !== null) {
                $errores[] = $busquedaOficina['error_colision'];
            }

            $estudianteId = $busquedaOficina['estudiante_id'];
            /** @var InscripcionTaller|null $insPrevia */
            $insPrevia = $estudianteId !== null ? $inscripcionesDelAnio->get($estudianteId) : null;
            $matPrevia = $estudianteId !== null ? $matriculasDelAnio->get($estudianteId) : null;

            $tallerPrevioId = $insPrevia?->taller_id !== null ? (int) $insPrevia->taller_id : null;
            $tallerPrevioNombre = $tallerPrevioId !== null
                ? ($mapaTalleresPorId->get($tallerPrevioId)['nombre'] ?? "Taller #{$tallerPrevioId}")
                : null;

            $tallerDestinoId = $tallerResuelto !== null ? (int) $tallerResuelto['id'] : null;
            $tallerDestinoNombre = $tallerResuelto !== null
                ? (string) $tallerResuelto['nombre']
                : ($tallerPrevioNombre ?? 'Sin taller registrado');

            $esSalida = in_array($estadoMatricula, ['trasladado', 'retirado'], true);
            $esCambioTaller = ! $esSalida
                && $tallerPrevioId !== null
                && $tallerDestinoId !== null
                && $tallerPrevioId !== $tallerDestinoId;

            $grupo = 'nuevo';
            if ($errores !== []) {
                $grupo = 'error';
            } elseif ($esSalida) {
                $grupo = 'salida';
            } elseif ($esCambioTaller) {
                $grupo = 'cambio_taller';
            } elseif ($insPrevia !== null && $tallerPrevioId === $tallerDestinoId && ($matPrevia['estado'] ?? '') === 'matriculado') {
                $grupo = 'sin_cambios';
            }

            $operacionEtiqueta = match ($grupo) {
                'error' => 'Con observaciones',
                'salida' => 'Marcar '.strtoupper($estadoMatricula).($tallerDestinoId === null && $tallerPrevioId === null ? ' (Sin taller registrado)' : ''),
                'cambio_taller' => "Cambiar taller: {$tallerPrevioNombre} → {$tallerDestinoNombre}",
                'sin_cambios' => 'Ya inscrito en el mismo taller',
                default => ($matPrevia === null ? 'Matricular y asignar ' : 'Asignar ').$tallerDestinoNombre,
            };

            $valido = $errores === [];
            if ($valido) {
                $validas++;
                if ($grupo === 'salida') {
                    $salidasSincronizadas++;
                } elseif ($grupo === 'cambio_taller') {
                    $cambiosTaller++;
                } elseif ($grupo === 'nuevo') {
                    $nuevasAsignaciones++;
                }
            } else {
                $conErrores++;
            }

            $gradoEtiqueta = $seccionResuelta ? "{$seccionResuelta['grado']} {$seccionResuelta['letra']}" : '—';

            $filasEvaluadas[] = [
                'fila' => $numFila,
                'grupo' => $grupo,
                'operacion_etiqueta' => $operacionEtiqueta,
                'valido' => $valido,
                'errores' => $errores,
                'estudiante_id' => $estudianteId,
                'grado_etiqueta' => $gradoEtiqueta,
                'taller_anterior_nombre' => $tallerPrevioNombre,
                'taller_destino_nombre' => $tallerDestinoNombre,
                'datos' => [
                    'anio_escolar_id' => $anioEscolarId,
                    'seccion_id' => $seccionResuelta ? (int) $seccionResuelta['id'] : null,
                    'grado_id' => $seccionResuelta ? (int) $seccionResuelta['grado_id'] : null,
                    'apellido_paterno' => $apellidoPaterno ?? '',
                    'apellido_materno' => $apellidoMaterno,
                    'nombres' => $nombres ?? '',
                    'tipo_documento' => $tipoDoc,
                    'numero_documento' => $numDoc,
                    'codigo_siagie' => $codigoSiagie,
                    'estado_matricula' => $estadoMatricula,
                    'taller_id' => $tallerDestinoId,
                    'modulo_formativo' => $moduloFormativo,
                ],
            ];
        }

        $loteId = (string) Str::uuid();
        $resumen = [
            'lote_id' => $loteId,
            'anio_escolar_id' => $anioEscolarId,
            'nombre_archivo' => $archivo->getClientOriginalName(),
            'generado_en' => now()->toIso8601String(),
            'grado_detectado' => $gradoEncabezado,
            'seccion_detectada' => $seccionEncabezado,
            'total_filas' => count($filasEvaluadas),
            'validas' => $validas,
            'con_errores' => $conErrores,
            'nuevas_asignaciones' => $nuevasAsignaciones,
            'cambios_taller' => $cambiosTaller,
            'salidas_sincronizadas' => $salidasSincronizadas,
            'filas' => $filasEvaluadas,
        ];

        $almacenados = session()->get(self::SESSION_KEY, []);
        if (! is_array($almacenados)) {
            $almacenados = [];
        }
        $almacenados[$loteId] = $resumen;
        if (count($almacenados) > 3) {
            $almacenados = array_slice($almacenados, -3, 3, true);
        }
        session()->put(self::SESSION_KEY, $almacenados);

        return $resumen;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function obtenerPrevisualizacion(?string $loteId): ?array
    {
        if ($loteId === null || trim($loteId) === '') {
            return null;
        }

        $almacenados = session()->get(self::SESSION_KEY, []);

        return is_array($almacenados) && isset($almacenados[$loteId])
            ? $almacenados[$loteId]
            : null;
    }

    /**
     * @return array{
     *   matriculados_oficina:int,
     *   asignados_taller:int,
     *   cambios_taller:int,
     *   salidas_registradas:int,
     *   omitidos:int
     * }
     */
    public function confirmar(string $loteId, int $usuarioId, bool $omitirErrores = false): array
    {
        $lote = $this->obtenerPrevisualizacion($loteId);
        if ($lote === null) {
            throw ValidationException::withMessages([
                'lote_id' => 'La vista previa expiró o no existe. Vuelva a analizar el archivo Excel.',
            ]);
        }

        $anioId = (int) ($lote['anio_escolar_id'] ?? 0);
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado está cerrado y no admite confirmación.',
            ]);
        }

        if (($lote['total_filas'] ?? 0) === 0) {
            throw ValidationException::withMessages([
                'lote_id' => 'El archivo seleccionado no contiene filas con datos.',
            ]);
        }

        if (($lote['con_errores'] ?? 0) > 0 && ! $omitirErrores) {
            throw ValidationException::withMessages([
                'lote_id' => 'Existen filas con observaciones. Corrija el Excel o marque la opción para procesar únicamente las filas válidas.',
            ]);
        }

        if (($lote['validas'] ?? 0) === 0) {
            throw ValidationException::withMessages([
                'lote_id' => 'No hay filas válidas para importar.',
            ]);
        }

        $resultado = DB::transaction(function () use ($lote, $anioId, $usuarioId) {
            $matriculadosOficina = 0;
            $asignadosTaller = 0;
            $cambiosTaller = 0;
            $salidasRegistradas = 0;
            $omitidos = 0;
            $fechaHoy = now()->toDateString();

            foreach ($lote['filas'] as $fila) {
                if (! ($fila['valido'] ?? false)) {
                    $omitidos++;

                    continue;
                }

                $datos = $fila['datos'];
                $sinc = $this->sincronizacionOficina->asegurarEstudianteYMatricula([
                    'anio_escolar_id' => $anioId,
                    'seccion_id' => (int) $datos['seccion_id'],
                    'apellido_paterno' => (string) $datos['apellido_paterno'],
                    'apellido_materno' => $datos['apellido_materno'],
                    'nombres' => (string) $datos['nombres'],
                    'tipo_documento' => $datos['tipo_documento'],
                    'numero_documento' => $datos['numero_documento'],
                    'codigo_siagie' => $datos['codigo_siagie'],
                    'estado_matricula' => (string) $datos['estado_matricula'],
                    'fecha_salida' => in_array($datos['estado_matricula'], ['trasladado', 'retirado'], true) ? $fechaHoy : null,
                    'motivo_salida' => in_array($datos['estado_matricula'], ['trasladado', 'retirado'], true)
                        ? 'Actualización masiva desde Subdirección de Talleres'
                        : null,
                ]);

                if ($sinc['matricula_nueva']) {
                    $matriculadosOficina++;
                }

                $estudianteId = $sinc['estudiante_id'];
                $matriculaId = $sinc['matricula_id'];
                $gradoId = $sinc['grado_id'];
                $seccionId = $sinc['seccion_id'];
                $estadoFinal = $sinc['estado_matricula'];
                $tallerId = $datos['taller_id'] !== null ? (int) $datos['taller_id'] : null;

                $inscripcion = InscripcionTaller::query()
                    ->where('estudiante_id', $estudianteId)
                    ->where('anio_escolar_id', $anioId)
                    ->first();

                if (in_array($estadoFinal, ['trasladado', 'retirado'], true)) {
                    if ($inscripcion === null) {
                        $inscripcion = InscripcionTaller::create([
                            'matricula_id' => $matriculaId,
                            'estudiante_id' => $estudianteId,
                            'anio_escolar_id' => $anioId,
                            'taller_id' => $tallerId,
                            'origen' => 'primera_asignacion',
                            'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                            'fecha_asignacion' => $fechaHoy,
                        ]);
                    } elseif ($tallerId !== null && (int) ($inscripcion->taller_id ?? 0) !== $tallerId) {
                        $inscripcion->fill([
                            'taller_id' => $tallerId,
                            'asignado_por' => $usuarioId > 0 ? $usuarioId : $inscripcion->asignado_por,
                        ])->save();
                    }

                    if ($inscripcion->taller_id !== null) {
                        $this->generarPagos->sincronizarParaInscripcion($inscripcion);
                    }
                    $salidasRegistradas++;

                    continue;
                }

                // Estudiante con matricula DEFINITIVA ('matriculado')
                if ($inscripcion === null) {
                    $ultimaPrevia = InscripcionTaller::query()
                        ->where('estudiante_id', $estudianteId)
                        ->where('anio_escolar_id', '<>', $anioId)
                        ->whereNotNull('taller_id')
                        ->orderByDesc('id')
                        ->first();

                    $esHeredado = $ultimaPrevia !== null && (int) $ultimaPrevia->taller_id === $tallerId;

                    $inscripcion = InscripcionTaller::create([
                        'matricula_id' => $matriculaId,
                        'estudiante_id' => $estudianteId,
                        'anio_escolar_id' => $anioId,
                        'taller_id' => $tallerId,
                        'origen' => $esHeredado ? 'heredado' : 'primera_asignacion',
                        'asignado_por' => $esHeredado ? null : ($usuarioId > 0 ? $usuarioId : null),
                        'fecha_asignacion' => $fechaHoy,
                    ]);
                    $this->generarPagos->sincronizarParaInscripcion($inscripcion);
                    $asignadosTaller++;
                } elseif ($inscripcion->taller_id === null && $tallerId !== null) {
                    $inscripcion->fill([
                        'matricula_id' => $matriculaId,
                        'taller_id' => $tallerId,
                        'origen' => 'primera_asignacion',
                        'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                        'fecha_asignacion' => $fechaHoy,
                    ])->save();
                    $this->generarPagos->sincronizarParaInscripcion($inscripcion);
                    $asignadosTaller++;
                } elseif ($tallerId !== null && (int) $inscripcion->taller_id !== $tallerId) {
                    $tallerOrigenId = (int) $inscripcion->taller_id;
                    $inscripcion->fill([
                        'taller_id' => $tallerId,
                        'origen' => 'cambio',
                        'asignado_por' => $usuarioId > 0 ? $usuarioId : null,
                        'fecha_asignacion' => $fechaHoy,
                    ])->save();

                    $this->generarPagos->sincronizarParaInscripcion($inscripcion, reactivarTransferidos: true);

                    CambioTaller::create([
                        'inscripcion_id' => (int) $inscripcion->id,
                        'taller_origen_id' => $tallerOrigenId,
                        'taller_destino_id' => $tallerId,
                        'seccion_origen_id' => $seccionId,
                        'seccion_destino_id' => $seccionId,
                        'fecha_cambio' => $fechaHoy,
                        'motivo' => 'Actualización masiva de taller mediante importación Excel de Subdirección',
                        'transferencia_cuota' => false,
                        'registrado_por' => $usuarioId,
                        'creado_en' => now(),
                    ]);
                    $cambiosTaller++;
                }

                $moduloTexto = trim((string) ($datos['modulo_formativo'] ?? ''));
                if ($moduloTexto !== '' && $tallerId !== null && $gradoId > 0) {
                    $this->asegurarModuloFormativo($anioId, $tallerId, $gradoId, $moduloTexto);
                }
            }

            AuditoriaService::registrar(
                'importar_estudiantes_talleres',
                'inscripciones_taller',
                null,
                [
                    'archivo' => $lote['nombre_archivo'] ?? null,
                    'anio_escolar_id' => $anioId,
                    'matriculados_oficina' => $matriculadosOficina,
                    'asignados_taller' => $asignadosTaller,
                    'cambios_taller' => $cambiosTaller,
                    'salidas_registradas' => $salidasRegistradas,
                    'omitidos' => $omitidos,
                ],
            );

            return [
                'matriculados_oficina' => $matriculadosOficina,
                'asignados_taller' => $asignadosTaller,
                'cambios_taller' => $cambiosTaller,
                'salidas_registradas' => $salidasRegistradas,
                'omitidos' => $omitidos,
            ];
        });

        $almacenados = session()->get(self::SESSION_KEY, []);
        if (is_array($almacenados)) {
            unset($almacenados[$loteId]);
            session()->put(self::SESSION_KEY, $almacenados);
        }

        return $resultado;
    }

    private function asegurarModuloFormativo(int $anioId, int $tallerId, int $gradoId, string $moduloTexto): void
    {
        $yaExiste = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioId)
            ->where('taller_id', $tallerId)
            ->where('grado_id', $gradoId)
            ->exists();

        if ($yaExiste) {
            return;
        }

        $nombreCorto = trim(Str::limit($moduloTexto, 500, ''));
        if ($nombreCorto === '') {
            return;
        }

        ModuloFormativo::create([
            'anio_escolar_id' => $anioId,
            'taller_id' => $tallerId,
            'grado_id' => $gradoId,
            'nombre' => $nombreCorto,
            'descripcion' => mb_strlen($moduloTexto) > 500 ? $moduloTexto : null,
            'activo' => true,
        ]);
    }

    /**
     * @param  list<array{id:int, codigo:string, nombre:string}>  $talleresActivos
     * @return array{id:int, codigo:string, nombre:string}|null
     */
    private function buscarTallerActivo(string $texto, array $talleresActivos): ?array
    {
        return EspecialidadesSiagie::buscar($texto, $talleresActivos);
    }

    /**
     * @param  list<array{id:int, grado_id:int, grado_numero:int, grado:string, letra:string}>  $seccionesActivas
     * @param  array{id:int, grado_id:int, grado_numero:int, grado:string, letra:string}|null  $defecto
     * @return array{0: ?array<string, mixed>, 1: ?string}
     */
    private function resolverSeccion(
        ?string $gradoRaw,
        ?string $letraRaw,
        array $seccionesActivas,
        ?array $defecto,
        ?string $gradoEncabezado = null,
        ?string $seccionEncabezado = null,
    ): array {
        if ($gradoRaw === null && $letraRaw === null) {
            if ($defecto !== null) {
                return [$defecto, null];
            }
            if ($gradoEncabezado === null && $seccionEncabezado === null) {
                return [null, 'Indique el grado y sección en el Excel o seleccione una sección por defecto al subir.'];
            }
            $gradoRaw = $gradoEncabezado;
            $letraRaw = $seccionEncabezado;
        } else {
            $gradoRaw ??= $gradoEncabezado;
            $letraRaw ??= $seccionEncabezado;
        }

        $numeroGrado = $this->interpretarNumeroGrado($gradoRaw);
        $letra = $letraRaw !== null ? mb_strtoupper(trim($letraRaw)) : null;
        if ($letra !== null && str_starts_with($letra, 'SECCION ')) {
            $letra = trim(substr($letra, 8));
        }

        if ($numeroGrado === null || $letra === null || preg_match('/^[A-Z]$/', $letra) !== 1) {
            return [null, "Grado o sección inválidos ('{$gradoRaw}' / '{$letraRaw}')."];
        }

        $encontrada = collect($seccionesActivas)->first(
            fn (array $s) => (int) $s['grado_numero'] === $numeroGrado && $s['letra'] === $letra,
        );

        if ($encontrada === null) {
            return [null, "No existe la sección activa {$numeroGrado}° {$letra} en el año escolar seleccionado."];
        }

        return [$encontrada, null];
    }

    private function interpretarNumeroGrado(?string $gradoRaw): ?int
    {
        if ($gradoRaw === null) {
            return null;
        }

        $limpio = mb_strtolower(trim($gradoRaw));
        if (preg_match('/^([1-5])/', $limpio, $m) === 1) {
            return (int) $m[1];
        }

        return match (true) {
            str_contains($limpio, 'primer') => 1,
            str_contains($limpio, 'segund') => 2,
            str_contains($limpio, 'tercer') => 3,
            str_contains($limpio, 'cuart') => 4,
            str_contains($limpio, 'quint') => 5,
            default => null,
        };
    }

    private function resolverEstadoMatricula(?string $estadoRaw): ?string
    {
        if ($estadoRaw === null) {
            return 'matriculado';
        }

        $norm = Str::slug(mb_strtolower($estadoRaw), '_');

        return match (true) {
            in_array($norm, ['definitiva', 'matriculado', 'activo', 'regular', 'ratificado'], true) => 'matriculado',
            in_array($norm, ['trasladado', 'traslado', 'traslado_externo'], true) => 'trasladado',
            in_array($norm, ['retirado', 'retiro'], true) => 'retirado',
            default => null,
        };
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: list<string>}
     */
    private function normalizarDocumento(?string $tipoRaw, ?string $numRaw): array
    {
        $errores = [];
        $num = $numRaw !== null ? trim($numRaw) : '';
        if (in_array(mb_strtoupper($num), ['', 'NO TIENE', 'SIN DOCUMENTO', '-'], true)) {
            return [null, null, []];
        }

        $tipoSlug = Str::slug(mb_strtolower((string) ($tipoRaw ?? '')), '_');
        $tipo = match (true) {
            in_array($tipoSlug, ['dni', 'documento_nacional_de_identidad'], true) => 'dni',
            in_array($tipoSlug, ['ce', 'carne_de_extranjeria', 'carnet_de_extranjeria'], true) => 'ce',
            str_contains($tipoSlug, 'pasaporte') => 'pasaporte',
            default => preg_match('/^[0-9]{8}$/', $num) === 1 ? 'dni' : 'otro',
        };

        if ($tipo === 'dni') {
            if (preg_match('/^[0-9]{8}$/', $num) !== 1) {
                $errores[] = "El DNI '{$num}' debe tener exactamente 8 dígitos.";
            }
        } else {
            $num = strtoupper($num);
            if (preg_match('/^[A-Z0-9-]{4,15}$/', $num) !== 1) {
                $errores[] = "El documento '{$num}' debe tener entre 4 y 15 caracteres alfanuméricos.";
            }
        }

        return [$tipo, $num, $errores];
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function normalizarSiagie(mixed $raw): array
    {
        if ($raw === null) {
            return [null, null];
        }
        $texto = trim((string) $raw);
        if ($texto === '' || $texto === '-') {
            return [null, null];
        }
        $limpio = preg_replace('/\s+/', '', $texto) ?? $texto;
        if (preg_match('/^[0-9]{14}$/', $limpio) !== 1) {
            return [null, "El Código SIAGIE '{$texto}' debe tener exactamente 14 dígitos numéricos."];
        }

        return [$limpio, null];
    }

    /**
     * @param  array<string, mixed>  $valores
     * @param  list<string>  $claves
     */
    private function extraerValor(array $valores, array $claves): mixed
    {
        foreach ($claves as $clave) {
            if (array_key_exists($clave, $valores) && $valores[$clave] !== null && trim((string) $valores[$clave]) !== '') {
                return $valores[$clave];
            }
        }

        return null;
    }

    private function limpiarTexto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $t = trim((string) (preg_replace('/\s+/u', ' ', (string) $valor) ?? $valor));

        return $t === '' ? null : $t;
    }

    private function limpiarCodigo(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }
        $t = trim((string) $valor);

        return $t === '' ? null : $t;
    }
}

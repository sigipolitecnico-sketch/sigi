<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Imports\NominaSiagieExcelImport;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Support\ValidadorIdentificacion;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Maatwebsite\Excel\Facades\Excel;

final class ImportarNominaSiagieService
{
    private const SESSION_KEY = 'oficina.importaciones_nomina';

    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly GuardarEstudianteService $guardarEstudiante,
        private readonly MatricularEstudianteService $matricularEstudiante,
        private readonly EstadoMatriculaService $estadoMatricula,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function previsualizar(
        UploadedFile $archivo,
        int $anioEscolarId,
        ?int $seccionDefectoId = null,
    ): array {
        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden importar nóminas en un año escolar cerrado.',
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

        $lector = new NominaSiagieExcelImport;
        Excel::import($lector, $archivo);

        $filasCrudas = $lector->filas();
        $gradoEncabezado = ValidadorIdentificacion::limpiarTexto($lector->gradoDetectado());
        $seccionEncabezado = ValidadorIdentificacion::limpiarTexto($lector->seccionDetectada());

        $existentesPorDoc = Estudiante::query()
            ->whereNotNull('numero_documento')
            ->get()
            ->keyBy('numero_documento');

        $existentesPorSiagie = Estudiante::query()
            ->whereNotNull('codigo_siagie')
            ->get()
            ->keyBy('codigo_siagie');

        $matriculasDelAnio = Matricula::query()
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('estado', '<>', 'anulada')
            ->get()
            ->keyBy('estudiante_id');

        $seccionIdsExistentes = $matriculasDelAnio
            ->pluck('seccion_id')
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();
        $mapaSeccionesExistentes = $this->anioEscolarService->seccionesPorIds($seccionIdsExistentes);

        $estudiantesConHistorialPrevio = Matricula::query()
            ->where('anio_escolar_id', '<>', $anioEscolarId)
            ->where('estado', '<>', 'anulada')
            ->distinct()
            ->pluck('estudiante_id')
            ->flip();

        $docsVistos = [];
        $siagiesVistos = [];
        $filasEvaluadas = [];

        $validas = 0;
        $conErrores = 0;
        $nuevasMatriculas = 0;
        $actualizacionesFicha = 0;
        $reubicacionesSeccion = 0;

        $defectoElegido = $seccionDefectoId !== null && $seccionDefectoId > 0
            ? $mapaSeccionPorId->get($seccionDefectoId)
            : null;

        foreach ($filasCrudas as $entrada) {
            $numFila = $entrada['fila'];
            $valores = $entrada['valores'];
            $errores = [];

            $apellidoPaterno = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['apellido_paterno', 'paterno', 'primer_apellido', 'ap_paterno'])
            );
            $apellidoMaterno = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['apellido_materno', 'materno', 'segundo_apellido', 'ap_materno'])
            );
            $nombres = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['nombres', 'nombre'])
            );

            $tipoDocRaw = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['tipo_documento', 'tipo_de_documento', 'tipo_doc', 'tip_doc'])
            );
            $numDocRaw = ValidadorIdentificacion::limpiarCodigo(
                $this->extraerValor($valores, ['numero_documento', 'numero_de_documento', 'nro_documento', 'dni', 'documento'])
            );

            // En nominas SIAGIE a veces viene solo la columna DNI/Documento de 8 digitos sin tipo_documento
            if ($tipoDocRaw === null && $numDocRaw !== null) {
                $tipoDocRaw = preg_match('/^[0-9]{8}$/', $numDocRaw) ? 'dni' : 'otro';
            }

            $doc = ValidadorIdentificacion::normalizarDocumento($tipoDocRaw, $numDocRaw);
            foreach ($doc['errores'] as $errDoc) {
                $errores[] = $errDoc;
            }

            // PROHIBIDO autogenerar codigo_siagie: solo se lee si la columna existe y trae valor
            $siagieRaw = $this->extraerValor($valores, [
                'codigo_siagie',
                'codigo_del_estudiante',
                'cod_estudiante',
                'codigo_modular_estudiante',
                'siagie',
            ]);
            $siagie = ValidadorIdentificacion::normalizarSiagie($siagieRaw);
            if ($siagie['error'] !== null) {
                $errores[] = $siagie['error'];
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

            if ($doc['numero_documento'] !== null) {
                $claveDoc = $doc['numero_documento'];
                if (isset($docsVistos[$claveDoc])) {
                    $errores[] = "Número de documento duplicado en el archivo (repetido con fila {$docsVistos[$claveDoc]}).";
                } else {
                    $docsVistos[$claveDoc] = $numFila;
                }
            }

            if ($siagie['codigo_siagie'] !== null) {
                $claveSiagie = $siagie['codigo_siagie'];
                if (isset($siagiesVistos[$claveSiagie])) {
                    $errores[] = "Código SIAGIE duplicado en el archivo (repetido con fila {$siagiesVistos[$claveSiagie]}).";
                } else {
                    $siagiesVistos[$claveSiagie] = $numFila;
                }
            }

            // Resolver grado y seccion de la fila, de la seccion por defecto elegida o del encabezado institucional SIAGIE
            $gradoRaw = ValidadorIdentificacion::limpiarTexto($this->extraerValor($valores, ['grado', 'nro_grado', 'grado_estudio']));
            $letraRaw = ValidadorIdentificacion::limpiarTexto($this->extraerValor($valores, ['seccion', 'letra', 'sec']));

            [$seccionResuelta, $errorSeccion] = $this->resolverSeccion(
                gradoRaw: $gradoRaw,
                letraRaw: $letraRaw,
                seccionesActivas: $seccionesActivas,
                defecto: $defectoElegido,
                gradoEncabezado: $gradoEncabezado,
                seccionEncabezado: $seccionEncabezado,
            );

            if ($errorSeccion !== null) {
                $errores[] = $errorSeccion;
            }

            // Coincidencia contra fichas existentes (sin duplicar ni mezclar dos estudiantes distintos)
            /** @var Estudiante|null $porSiagie */
            $porSiagie = $siagie['codigo_siagie'] !== null ? $existentesPorSiagie->get($siagie['codigo_siagie']) : null;
            /** @var Estudiante|null $porDoc */
            $porDoc = $doc['numero_documento'] !== null ? $existentesPorDoc->get($doc['numero_documento']) : null;

            if ($porSiagie !== null && $porDoc !== null && (int) $porSiagie->id !== (int) $porDoc->id) {
                $errores[] = 'El código SIAGIE y el número de documento pertenecen a dos estudiantes distintos en el sistema.';
            }

            $coincidencia = $porSiagie ?? $porDoc;
            if (
                $coincidencia === null
                && $siagie['codigo_siagie'] === null
                && $doc['numero_documento'] === null
                && $apellidoPaterno !== null
                && $nombres !== null
            ) {
                $coincidencia = $this->buscarMatriculadoSinDocumentoPorNombre(
                    $anioEscolarId,
                    $apellidoPaterno,
                    $apellidoMaterno,
                    $nombres,
                );
            }

            $tipoRaw = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['tipo_matricula', 'situacion_matricula', 'tipo', 'condicion'])
            );
            $tipoMatricula = $this->resolverTipoMatricula(
                $tipoRaw,
                $coincidencia !== null && $estudiantesConHistorialPrevio->has($coincidencia->id),
            );
            if ($tipoMatricula === null) {
                $errores[] = "Tipo de matrícula inválido ('{$tipoRaw}'). Use nuevo, continuador o traslado.";
            }

            $estadoMatRaw = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['estado_de_matricula', 'estado_matricula'])
            );
            $estadoMatricula = $this->resolverEstadoMatricula($estadoMatRaw);
            if ($estadoMatricula === null) {
                $errores[] = "Estado de matrícula inválido ('{$estadoMatRaw}'). Use DEFINITIVA, TRASLADADO o RETIRADO.";
            }

            $especialidadOcupacional = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['especialidad_ocupacional', 'especialidad', 'taller', 'taller_tecnico'])
            );
            $moduloFormativo = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['modulo_formativo', 'modulo', 'nombre_modulo'])
            );

            $direccion = ValidadorIdentificacion::limpiarTexto($this->extraerValor($valores, ['direccion', 'domicilio']));

            // Datos opcionales del apoderado
            $apoApellidos = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['apoderado_apellidos', 'apellidos_apoderado'])
            );
            $apoNombres = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['apoderado_nombres', 'nombres_apoderado'])
            );
            $apoCompleto = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['apoderado', 'padre_madre_apoderado', 'nombre_apoderado'])
            );
            if ($apoApellidos === null && $apoNombres === null && $apoCompleto !== null) {
                [$apoApellidos, $apoNombres] = $this->separarNombreApoderado($apoCompleto);
            }

            $apoTipoDoc = ValidadorIdentificacion::limpiarTexto(
                $this->extraerValor($valores, ['apoderado_tipo_documento', 'tipo_doc_apoderado'])
            );
            $apoNumDoc = ValidadorIdentificacion::limpiarCodigo(
                $this->extraerValor($valores, ['apoderado_numero_documento', 'dni_apoderado', 'documento_apoderado'])
            );
            if ($apoTipoDoc === null && $apoNumDoc !== null) {
                $apoTipoDoc = preg_match('/^[0-9]{8}$/', $apoNumDoc) ? 'dni' : 'otro';
            }

            if ($apoTipoDoc !== null || $apoNumDoc !== null) {
                $docApo = ValidadorIdentificacion::normalizarDocumento($apoTipoDoc, $apoNumDoc, 'apo_tipo', 'apo_num');
                foreach ($docApo['errores'] as $errApo) {
                    $errores[] = 'Apoderado: '.$errApo;
                }
                $apoTipoDoc = $docApo['tipo_documento'];
                $apoNumDoc = $docApo['numero_documento'];
            }

            $apoTelefono = ValidadorIdentificacion::limpiarCodigo(
                $this->extraerValor($valores, ['apoderado_telefono', 'telefono_apoderado', 'celular_apoderado', 'telefono', 'celular'])
            );

            if (($apoNumDoc !== null || $apoTelefono !== null) && ($apoApellidos === null || $apoNombres === null) && $coincidencia?->apoderado_id === null) {
                $errores[] = 'Para registrar datos del apoderado indique sus apellidos y nombres.';
            }

            /** @var Matricula|null $matriculaExistente */
            $matriculaExistente = $coincidencia !== null ? $matriculasDelAnio->get($coincidencia->id) : null;
            $yaMatriculadoEnAnio = $matriculaExistente !== null;
            $estadoDestino = $estadoMatricula ?? 'matriculado';

            $gradoDestinoEtiqueta = $seccionResuelta ? "{$seccionResuelta['grado']} {$seccionResuelta['letra']}" : '—';
            $seccionAnteriorId = $matriculaExistente !== null ? (int) $matriculaExistente->seccion_id : null;
            $secAnteriorInfo = $seccionAnteriorId !== null
                ? ($mapaSeccionesExistentes[$seccionAnteriorId] ?? $mapaSeccionPorId->get($seccionAnteriorId))
                : null;
            $seccionAnteriorEtiqueta = $secAnteriorInfo
                ? "{$secAnteriorInfo['grado']} {$secAnteriorInfo['letra']}"
                : null;

            $seccionDestinoId = $seccionResuelta ? (int) $seccionResuelta['id'] : null;
            $gradoDestinoId = $seccionResuelta ? (int) $seccionResuelta['grado_id'] : null;

            $cambiaEstadoSalida = $yaMatriculadoEnAnio
                && $matriculaExistente->estado !== $estadoDestino
                && in_array($estadoDestino, ['trasladado', 'retirado'], true);

            $cambiaSeccionEnAnio = $yaMatriculadoEnAnio
                && ! $cambiaEstadoSalida
                && $estadoDestino === 'matriculado'
                && $matriculaExistente->estado === 'matriculado'
                && $seccionDestinoId !== null
                && $seccionAnteriorId !== $seccionDestinoId;

            $accion = match (true) {
                $cambiaSeccionEnAnio => 'actualizar_y_mover_seccion',
                $yaMatriculadoEnAnio => 'actualizar_ficha',
                $coincidencia !== null => 'matricular_existente',
                default => 'crear_y_matricular',
            };

            $operacionEtiqueta = match (true) {
                $cambiaEstadoSalida => "Actualizar ficha y marcar {$estadoDestino}",
                $accion === 'actualizar_y_mover_seccion' => 'Actualizar ficha y mover de '
                    .($seccionAnteriorEtiqueta ?? 'sección previa')
                    ." a {$gradoDestinoEtiqueta}",
                $accion === 'actualizar_ficha' => 'Actualizar ficha (ya matriculado)',
                $estadoDestino !== 'matriculado' && $coincidencia !== null => "Registrar matrícula ({$estadoDestino})",
                $estadoDestino !== 'matriculado' => "Crear ficha y registrar ({$estadoDestino})",
                $accion === 'matricular_existente' => 'Matricular ficha existente',
                default => 'Crear ficha y matricular',
            };

            $valido = $errores === [];
            if ($valido) {
                $validas++;
                if ($yaMatriculadoEnAnio) {
                    $actualizacionesFicha++;
                    if ($cambiaSeccionEnAnio) {
                        $reubicacionesSeccion++;
                    }
                } else {
                    $nuevasMatriculas++;
                }
            } else {
                $conErrores++;
            }

            $filasEvaluadas[] = [
                'fila' => $numFila,
                'accion' => $accion,
                'operacion_etiqueta' => $operacionEtiqueta,
                'estudiante_id' => $coincidencia?->id,
                'valido' => $valido,
                'errores' => $errores,
                'seccion_anterior_id' => $seccionAnteriorId,
                'seccion_anterior_etiqueta' => $seccionAnteriorEtiqueta,
                'grado_etiqueta' => $gradoDestinoEtiqueta,
                'datos' => [
                    'anio_escolar_id' => $anioEscolarId,
                    'seccion_id' => $seccionDestinoId,
                    'grado_id' => $gradoDestinoId,
                    'tipo' => $tipoMatricula ?? 'nuevo',
                    'estado_matricula' => $estadoDestino,
                    'especialidad_ocupacional' => $especialidadOcupacional,
                    'modulo_formativo' => $moduloFormativo,
                    'apellido_paterno' => $apellidoPaterno ?? '',
                    'apellido_materno' => $apellidoMaterno,
                    'nombres' => $nombres ?? '',
                    'tipo_documento' => $doc['tipo_documento'],
                    'numero_documento' => $doc['numero_documento'],
                    'codigo_siagie' => $siagie['codigo_siagie'],
                    'direccion' => $direccion,
                    'apoderado_apellidos' => $apoApellidos,
                    'apoderado_nombres' => $apoNombres,
                    'apoderado_tipo_documento' => $apoTipoDoc,
                    'apoderado_numero_documento' => $apoNumDoc,
                    'apoderado_telefono' => $apoTelefono,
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
            'nuevas_matriculas' => $nuevasMatriculas,
            'actualizaciones_ficha' => $actualizacionesFicha,
            'reubicaciones_seccion' => $reubicacionesSeccion,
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
     * @return array{matriculados: int, fichas_actualizadas: int, secciones_reubicadas: int, omitidos: int}
     */
    public function confirmar(string $loteId, bool $omitirErrores = false): array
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

        $seccionesMapa = collect($this->anioEscolarService->seccionesDelAnio($anioId))->keyBy('id');

        $resultado = DB::transaction(function () use ($lote, $anioId, $seccionesMapa) {
            $matriculados = 0;
            $fichasActualizadas = 0;
            $seccionesReubicadas = 0;
            $omitidos = 0;

            foreach ($lote['filas'] as $fila) {
                if (! ($fila['valido'] ?? false)) {
                    $omitidos++;

                    continue;
                }

                $datos = $fila['datos'];
                $payloadLimpio = $this->construirPayloadActualizacion($datos);

                $coincidencia = null;
                if (! empty($datos['codigo_siagie'])) {
                    $coincidencia = Estudiante::query()->where('codigo_siagie', $datos['codigo_siagie'])->first();
                }
                if ($coincidencia === null && ! empty($datos['numero_documento'])) {
                    $coincidencia = Estudiante::query()->where('numero_documento', $datos['numero_documento'])->first();
                }
                if (
                    $coincidencia === null
                    && empty($datos['codigo_siagie'])
                    && empty($datos['numero_documento'])
                    && ! empty($datos['apellido_paterno'])
                    && ! empty($datos['nombres'])
                ) {
                    $coincidencia = $this->buscarMatriculadoSinDocumentoPorNombre(
                        $anioId,
                        (string) $datos['apellido_paterno'],
                        $datos['apellido_materno'] !== null ? (string) $datos['apellido_materno'] : null,
                        (string) $datos['nombres'],
                    );
                }

                $matriculaPrevia = $coincidencia !== null
                    ? Matricula::query()
                        ->where('estudiante_id', $coincidencia->id)
                        ->where('anio_escolar_id', $anioId)
                        ->where('estado', '<>', 'anulada')
                        ->first()
                    : null;

                $estadoDestino = (string) ($datos['estado_matricula'] ?? 'matriculado');
                $nuevaSeccionId = isset($datos['seccion_id']) ? (int) $datos['seccion_id'] : 0;
                $gradoId = isset($datos['grado_id']) && (int) $datos['grado_id'] > 0
                    ? (int) $datos['grado_id']
                    : ($nuevaSeccionId > 0 && $seccionesMapa->has($nuevaSeccionId)
                        ? (int) $seccionesMapa->get($nuevaSeccionId)['grado_id']
                        : null);

                if ($coincidencia !== null && $matriculaPrevia !== null) {
                    $this->guardarEstudiante->actualizar($coincidencia, $payloadLimpio);

                    if (in_array($estadoDestino, EstadoMatriculaService::ESTADOS_SALIDA, true)) {
                        // Pasa a trasladado/retirado: conserva intactas su inscripcion de taller y deudas
                        if ($matriculaPrevia->estado !== $estadoDestino) {
                            $this->estadoMatricula->cambiarEstadoSalida(
                                matricula: $matriculaPrevia,
                                nuevoEstado: $estadoDestino,
                                fechaSalida: now()->toDateString(),
                                motivo: 'Actualización de estado mediante importación de nómina SIAGIE en Oficina',
                            );
                        }
                    } else {
                        if ($matriculaPrevia->estado !== 'matriculado') {
                            $estadoAnterior = (string) $matriculaPrevia->estado;
                            $matriculaPrevia->fill(['estado' => 'matriculado'])->save();
                            $coincidencia->fill([
                                'estado' => 'activo',
                                'fecha_salida' => null,
                                'motivo_salida' => null,
                            ])->save();

                            AuditoriaService::registrar(
                                'reactivar_matricula_nomina',
                                $matriculaPrevia,
                                ['estado' => $estadoAnterior],
                                ['estado' => 'matriculado'],
                                'Reactivación a matrícula definitiva mediante nómina SIAGIE',
                            );
                        }

                        if (
                            $matriculaPrevia->estado === 'matriculado'
                            && $nuevaSeccionId > 0
                            && (int) $matriculaPrevia->seccion_id !== $nuevaSeccionId
                        ) {
                            $seccionAnteriorId = (int) $matriculaPrevia->seccion_id;
                            $this->matricularEstudiante->actualizar($matriculaPrevia, [
                                'seccion_id' => $nuevaSeccionId,
                            ]);

                            AuditoriaService::registrar(
                                'reubicar_seccion_nomina',
                                $matriculaPrevia,
                                ['seccion_id' => $seccionAnteriorId],
                                ['seccion_id' => $nuevaSeccionId],
                                'Corrección de sección mediante reimportación de nómina Excel',
                            );

                            $seccionesReubicadas++;
                        }
                    }

                    $fichasActualizadas++;
                } else {
                    // Importar SIAGIE en Oficina registra/matricula estudiantes sin alimentar talleres ni modulos formativos
                    $payloadMatricula = $payloadLimpio;
                    $payloadMatricula['estado'] = $estadoDestino;
                    $payloadMatricula['grado_id'] = $gradoId;

                    $this->matricularEstudiante->matricular($payloadMatricula, $coincidencia);
                    $matriculados++;
                }
            }

            AuditoriaService::registrar(
                'importar_nomina_siagie',
                'matriculas',
                null,
                [
                    'archivo' => $lote['nombre_archivo'] ?? null,
                    'anio_escolar_id' => $anioId,
                    'matriculados' => $matriculados,
                    'fichas_actualizadas' => $fichasActualizadas,
                    'secciones_reubicadas' => $seccionesReubicadas,
                    'omitidos' => $omitidos,
                ],
            );

            return [
                'matriculados' => $matriculados,
                'fichas_actualizadas' => $fichasActualizadas,
                'secciones_reubicadas' => $seccionesReubicadas,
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

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function construirPayloadActualizacion(array $datos): array
    {
        $payload = [
            'anio_escolar_id' => $datos['anio_escolar_id'],
            'seccion_id' => $datos['seccion_id'],
            'tipo' => $datos['tipo'],
            'apellido_paterno' => $datos['apellido_paterno'],
            'apellido_materno' => $datos['apellido_materno'],
            'nombres' => $datos['nombres'],
        ];

        // Solo sobreescribe campos opcionales si la hoja trajo valor no vacio
        if ($datos['numero_documento'] !== null) {
            $payload['tipo_documento'] = $datos['tipo_documento'];
            $payload['numero_documento'] = $datos['numero_documento'];
        }
        if ($datos['codigo_siagie'] !== null) {
            $payload['codigo_siagie'] = $datos['codigo_siagie'];
        }
        if ($datos['direccion'] !== null) {
            $payload['direccion'] = $datos['direccion'];
        }
        if ($datos['apoderado_apellidos'] !== null) {
            $payload['apoderado_apellidos'] = $datos['apoderado_apellidos'];
        }
        if ($datos['apoderado_nombres'] !== null) {
            $payload['apoderado_nombres'] = $datos['apoderado_nombres'];
        }
        if ($datos['apoderado_numero_documento'] !== null) {
            $payload['apoderado_tipo_documento'] = $datos['apoderado_tipo_documento'];
            $payload['apoderado_numero_documento'] = $datos['apoderado_numero_documento'];
        }
        if ($datos['apoderado_telefono'] !== null) {
            $payload['apoderado_telefono'] = $datos['apoderado_telefono'];
        }

        return $payload;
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

        if ($numeroGrado === null || $letra === null || ! preg_match('/^[A-Z]$/', $letra)) {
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
        if (preg_match('/^([1-5])/', $limpio, $m)) {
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

    private function resolverTipoMatricula(?string $tipoRaw, bool $tieneHistorialPrevio): ?string
    {
        if ($tipoRaw === null) {
            return $tieneHistorialPrevio ? 'ratificacion' : 'nuevo';
        }

        $normalizado = Str::slug(mb_strtolower($tipoRaw), '_');

        return match (true) {
            in_array($normalizado, ['nuevo', 'ingresante', 'primera_vez'], true) => 'nuevo',
            in_array($normalizado, ['continuador', 'ratificacion', 'ratificado', 'promovido', 'repitente', 'continuidad'], true) => 'ratificacion',
            in_array($normalizado, ['traslado', 'trasladado', 'traslado_externo', 'reentrante'], true) => 'traslado',
            default => null,
        };
    }

    private function resolverEstadoMatricula(?string $estadoRaw): ?string
    {
        if ($estadoRaw === null) {
            return 'matriculado';
        }

        $normalizado = Str::slug(mb_strtolower($estadoRaw), '_');

        return match (true) {
            in_array($normalizado, ['definitiva', 'matriculado', 'matriculada', 'en_proceso', 'proceso'], true) => 'matriculado',
            in_array($normalizado, ['trasladado', 'trasladada'], true) => 'trasladado',
            in_array($normalizado, ['retirado', 'retirada'], true) => 'retirado',
            default => null,
        };
    }

    /**
     * @return array{0: ?string, 1: ?string}
     */
    private function separarNombreApoderado(string $completo): array
    {
        if (str_contains($completo, ',')) {
            [$ap, $nom] = array_pad(explode(',', $completo, 2), 2, '');

            return [trim($ap) ?: null, trim($nom) ?: null];
        }

        $partes = preg_split('/\s+/', trim($completo)) ?: [];
        if (count($partes) >= 3) {
            $ap = implode(' ', array_slice($partes, 0, 2));
            $nom = implode(' ', array_slice($partes, 2));

            return [$ap, $nom];
        }
        if (count($partes) === 2) {
            return [$partes[0], $partes[1]];
        }

        return [$completo, 'Sin especificar'];
    }

    private function buscarMatriculadoSinDocumentoPorNombre(
        int $anioEscolarId,
        string $apellidoPaterno,
        ?string $apellidoMaterno,
        string $nombres,
    ): ?Estudiante {
        $candidatos = Estudiante::query()
            ->whereNull('codigo_siagie')
            ->whereNull('numero_documento')
            ->whereRaw('LOWER(apellido_paterno) = ?', [mb_strtolower($apellidoPaterno)])
            ->when(
                $apellidoMaterno === null,
                fn ($q) => $q->whereNull('apellido_materno'),
                fn ($q) => $q->whereRaw('LOWER(apellido_materno) = ?', [mb_strtolower($apellidoMaterno)]),
            )
            ->whereRaw('LOWER(nombres) = ?', [mb_strtolower($nombres)])
            ->whereHas('matriculas', fn ($qm) => $qm->where('anio_escolar_id', $anioEscolarId)->where('estado', '<>', 'anulada'))
            ->limit(2)
            ->get();

        return $candidatos->count() === 1 ? $candidatos->first() : null;
    }
}

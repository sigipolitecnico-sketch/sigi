<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Contracts\SincronizacionMatriculaTalleresService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class SincronizacionMatriculaTalleresOficinaService implements SincronizacionMatriculaTalleresService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly GuardarEstudianteService $guardarEstudiante,
        private readonly EstadoMatriculaService $estadoMatricula,
    ) {}

    public function buscarCoincidenciaParaImportacion(
        ?string $codigoSiagie,
        ?string $numeroDocumento,
        ?string $apellidoPaterno = null,
        ?string $apellidoMaterno = null,
        ?string $nombres = null,
        ?int $anioEscolarId = null,
    ): array {
        $porSiagie = ($codigoSiagie !== null && trim($codigoSiagie) !== '')
            ? Estudiante::query()->where('codigo_siagie', trim($codigoSiagie))->first()
            : null;

        $porDoc = ($numeroDocumento !== null && trim($numeroDocumento) !== '')
            ? Estudiante::query()->where('numero_documento', trim($numeroDocumento))->first()
            : null;

        if ($porSiagie !== null && $porDoc !== null && (int) $porSiagie->id !== (int) $porDoc->id) {
            return [
                'estudiante_id' => null,
                'nombre_completo' => null,
                'error_colision' => 'El código SIAGIE y el número de documento pertenecen a dos estudiantes distintos en Oficina.',
            ];
        }

        $coincidencia = $porSiagie ?? $porDoc;

        if (
            $coincidencia === null
            && ($codigoSiagie === null || trim($codigoSiagie) === '')
            && ($numeroDocumento === null || trim($numeroDocumento) === '')
            && $apellidoPaterno !== null && trim($apellidoPaterno) !== ''
            && $nombres !== null && trim($nombres) !== ''
            && $anioEscolarId !== null && $anioEscolarId > 0
        ) {
            $coincidencia = $this->buscarSinDocumentoPorNombre(
                $anioEscolarId,
                $apellidoPaterno,
                $apellidoMaterno,
                $nombres,
            );
        }

        return [
            'estudiante_id' => $coincidencia !== null ? (int) $coincidencia->id : null,
            'nombre_completo' => $coincidencia?->nombreCompleto(),
            'error_colision' => null,
        ];
    }

    public function asegurarEstudianteYMatricula(array $datos): array
    {
        $anioId = (int) $datos['anio_escolar_id'];
        $seccionId = (int) $datos['seccion_id'];

        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado está cerrado y no admite modificaciones.',
            ]);
        }

        $secciones = $this->anioEscolarService->seccionesPorIds([$seccionId]);
        $seccionInfo = $secciones[$seccionId] ?? null;
        if ($seccionInfo === null) {
            throw ValidationException::withMessages([
                'seccion_id' => 'La sección indicada no existe en el año escolar seleccionado.',
            ]);
        }
        $gradoId = (int) ($seccionInfo['grado_id'] ?? 0);

        $estadoDestino = in_array($datos['estado_matricula'], ['matriculado', 'trasladado', 'retirado'], true)
            ? $datos['estado_matricula']
            : 'matriculado';

        return DB::transaction(function () use ($datos, $anioId, $seccionId, $gradoId, $estadoDestino) {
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
                $coincidencia = $this->buscarSinDocumentoPorNombre(
                    $anioId,
                    (string) $datos['apellido_paterno'],
                    $datos['apellido_materno'] ?? null,
                    (string) $datos['nombres'],
                );
            }

            $payloadFicha = [
                'apellido_paterno' => $datos['apellido_paterno'],
                'apellido_materno' => $datos['apellido_materno'] ?? null,
                'nombres' => $datos['nombres'],
            ];
            if (! empty($datos['numero_documento'])) {
                $payloadFicha['tipo_documento'] = $datos['tipo_documento'] ?? 'dni';
                $payloadFicha['numero_documento'] = $datos['numero_documento'];
            }
            if (! empty($datos['codigo_siagie'])) {
                $payloadFicha['codigo_siagie'] = $datos['codigo_siagie'];
            }

            $estudiante = $coincidencia === null
                ? $this->guardarEstudiante->crear($payloadFicha)
                : $this->guardarEstudiante->actualizar($coincidencia, $payloadFicha);

            $matricula = Matricula::query()
                ->where('estudiante_id', $estudiante->id)
                ->where('anio_escolar_id', $anioId)
                ->where('estado', '<>', 'anulada')
                ->first();

            $matriculaNueva = false;

            if ($matricula === null) {
                $tieneHistorialPrevio = Matricula::query()
                    ->where('estudiante_id', $estudiante->id)
                    ->where('anio_escolar_id', '<>', $anioId)
                    ->where('estado', '<>', 'anulada')
                    ->exists();

                $tipo = $estadoDestino === 'trasladado'
                    ? 'traslado'
                    : ($tieneHistorialPrevio ? 'ratificacion' : 'nuevo');

                $fechaHoy = now()->toDateString();

                if ($estadoDestino === 'matriculado') {
                    if ($estudiante->estado !== 'activo' || $estudiante->fecha_salida !== null) {
                        $estudiante->fill([
                            'estado' => 'activo',
                            'fecha_salida' => null,
                            'motivo_salida' => null,
                        ])->save();
                    }
                } else {
                    $estudiante->fill([
                        'estado' => $estadoDestino,
                        'fecha_salida' => $datos['fecha_salida'] ?? $estudiante->fecha_salida ?? $fechaHoy,
                        'motivo_salida' => $datos['motivo_salida'] ?? $estudiante->motivo_salida ?? 'Sincronizado desde Subdirección de Talleres',
                    ])->save();
                }

                $matricula = Matricula::create([
                    'estudiante_id' => $estudiante->id,
                    'anio_escolar_id' => $anioId,
                    'seccion_id' => $seccionId,
                    'tipo' => $tipo,
                    'estado' => $estadoDestino,
                    'fecha_matricula' => $fechaHoy,
                    'observacion' => 'Registrado mediante importación masiva de Subdirección de Talleres',
                ]);
                $matriculaNueva = true;

                AuditoriaService::registrar(
                    'matricula_importada_taller',
                    $matricula,
                    null,
                    [
                        'estudiante_id' => (int) $estudiante->id,
                        'anio_escolar_id' => $anioId,
                        'seccion_id' => $seccionId,
                        'estado' => $estadoDestino,
                    ],
                );
            } else {
                if (in_array($estadoDestino, EstadoMatriculaService::ESTADOS_SALIDA, true)) {
                    if ($matricula->estado !== $estadoDestino) {
                        $this->estadoMatricula->cambiarEstadoSalida(
                            matricula: $matricula,
                            nuevoEstado: $estadoDestino,
                            fechaSalida: $datos['fecha_salida'] ?? now()->toDateString(),
                            motivo: $datos['motivo_salida'] ?? 'Actualización masiva desde Subdirección de Talleres',
                        );
                        $matricula->refresh();
                    }
                } else {
                    if ($matricula->estado !== 'matriculado') {
                        $this->reactivarInterno(
                            $matricula,
                            'Reactivación a matrícula definitiva mediante importación de Subdirección de Talleres',
                        );
                        $matricula->refresh();
                    }

                    if ((int) $matricula->seccion_id !== $seccionId) {
                        $secAnterior = (int) $matricula->seccion_id;
                        $matricula->fill(['seccion_id' => $seccionId])->save();

                        AuditoriaService::registrar(
                            'reubicar_seccion_taller',
                            $matricula,
                            ['seccion_id' => $secAnterior],
                            ['seccion_id' => $seccionId],
                            'Actualización de sección desde importación de Subdirección de Talleres',
                        );
                    }
                }
            }

            return [
                'estudiante_id' => (int) $estudiante->id,
                'matricula_id' => (int) $matricula->id,
                'seccion_id' => (int) $matricula->seccion_id,
                'grado_id' => $gradoId,
                'estado_matricula' => (string) $matricula->estado,
                'matricula_nueva' => $matriculaNueva,
            ];
        });
    }

    public function registrarSalida(
        int $matriculaId,
        string $nuevoEstado,
        string $fechaSalida,
        string $motivo,
    ): void {
        $matricula = Matricula::query()->with('estudiante')->findOrFail($matriculaId);

        $this->estadoMatricula->cambiarEstadoSalida(
            matricula: $matricula,
            nuevoEstado: $nuevoEstado,
            fechaSalida: $fechaSalida,
            motivo: $motivo,
        );
    }

    public function reactivarMatricula(int $matriculaId, string $motivo): void
    {
        $matricula = Matricula::query()->with('estudiante')->findOrFail($matriculaId);

        if ($this->anioEscolarService->estaCerrado((int) $matricula->anio_escolar_id)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se puede reactivar la situación de un estudiante en un año escolar cerrado.',
            ]);
        }

        if ($matricula->estaAnulada()) {
            throw ValidationException::withMessages([
                'matricula' => 'No se puede reactivar una matrícula anulada.',
            ]);
        }

        if ($matricula->estado === 'matriculado') {
            return;
        }

        $motivoLimpio = trim($motivo) !== '' ? trim($motivo) : 'Reactivación desde apartado Trasladados y Retirados';

        DB::transaction(fn () => $this->reactivarInterno($matricula, $motivoLimpio));
    }

    private function reactivarInterno(Matricula $matricula, string $motivo): void
    {
        $estadoAnterior = (string) $matricula->estado;
        $matricula->fill(['estado' => 'matriculado'])->save();

        $estudiante = $matricula->estudiante;
        if ($estudiante !== null) {
            $estudiante->fill([
                'estado' => 'activo',
                'fecha_salida' => null,
                'motivo_salida' => null,
            ])->save();
        }

        AuditoriaService::registrar(
            'reactivar_matricula_salida',
            $matricula,
            ['estado' => $estadoAnterior],
            ['estado' => 'matriculado'],
            $motivo,
        );
    }

    private function buscarSinDocumentoPorNombre(
        int $anioEscolarId,
        string $paterno,
        ?string $materno,
        string $nombres,
    ): ?Estudiante {
        $query = Estudiante::query()
            ->whereNull('numero_documento')
            ->whereNull('codigo_siagie')
            ->whereRaw('LOWER(apellido_paterno) = ?', [mb_strtolower(trim($paterno))])
            ->whereRaw('LOWER(nombres) = ?', [mb_strtolower(trim($nombres))])
            ->whereHas('matriculas', fn ($q) => $q->where('anio_escolar_id', $anioEscolarId)->where('estado', '<>', 'anulada'));

        if ($materno !== null && trim($materno) !== '') {
            $query->whereRaw('LOWER(COALESCE(apellido_materno, \'\')) = ?', [mb_strtolower(trim($materno))]);
        }

        return $query->first();
    }
}

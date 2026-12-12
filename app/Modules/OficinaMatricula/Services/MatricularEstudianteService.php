<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Events\EstudianteMatriculado;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Support\ValidadorIdentificacion;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MatricularEstudianteService
{
    public const TIPOS_MATRICULA = ['nuevo', 'ratificacion', 'traslado'];

    public const ESTADOS_INICIALES = ['matriculado', 'trasladado', 'retirado'];

    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly GuardarEstudianteService $guardarEstudiante,
    ) {}

    /**
     * Crea o actualiza la ficha del estudiante y registra su matricula anual.
     * Si el estado inicial es 'matriculado', dispara EstudianteMatriculado.
     *
     * @param  array<string, mixed>  $datos
     */
    public function matricular(array $datos, ?Estudiante $estudianteExistente = null): Matricula
    {
        $anioId = (int) ($datos['anio_escolar_id'] ?? 0);
        $seccionId = (int) ($datos['seccion_id'] ?? 0);
        $tipo = (string) ($datos['tipo'] ?? 'nuevo');
        $estado = (string) ($datos['estado'] ?? 'matriculado');
        $fechaMatricula = ValidadorIdentificacion::limpiarTexto($datos['fecha_matricula'] ?? null) ?? now()->toDateString();
        $observacion = ValidadorIdentificacion::limpiarTexto($datos['observacion'] ?? null);

        $seccionInfo = $this->validarAnioYSeccion($anioId, $seccionId);

        if (! in_array($tipo, self::TIPOS_MATRICULA, true)) {
            throw ValidationException::withMessages([
                'tipo' => 'El tipo de matrícula debe ser nuevo, continuador o traslado.',
            ]);
        }

        if (! in_array($estado, self::ESTADOS_INICIALES, true)) {
            throw ValidationException::withMessages([
                'estado' => 'El estado de matrícula debe ser matriculado, trasladado o retirado.',
            ]);
        }

        if ($estudianteExistente !== null) {
            $this->asegurarSinMatriculaActivaEnAnio((int) $estudianteExistente->id, $anioId);
        }

        $matricula = DB::transaction(function () use ($datos, $estudianteExistente, $anioId, $seccionId, $tipo, $estado, $fechaMatricula, $observacion) {
            $estudiante = $estudianteExistente === null
                ? $this->guardarEstudiante->crear($datos)
                : $this->guardarEstudiante->actualizar($estudianteExistente, $datos);

            $this->asegurarSinMatriculaActivaEnAnio((int) $estudiante->id, $anioId);

            if ($estado === 'matriculado') {
                // Al matricularse con estado vigente en un nuevo periodo, el estado general vuelve a estar activo.
                if ($estudiante->estado !== 'activo' || $estudiante->fecha_salida !== null || $estudiante->motivo_salida !== null) {
                    $estudiante->fill([
                        'estado' => 'activo',
                        'fecha_salida' => null,
                        'motivo_salida' => null,
                    ]);
                    $estudiante->save();
                }
            } else {
                $estudiante->fill([
                    'estado' => $estado,
                    'fecha_salida' => $estudiante->fecha_salida ?? $fechaMatricula,
                    'motivo_salida' => $estudiante->motivo_salida ?? ($observacion ?? 'Registrado desde nómina SIAGIE'),
                ]);
                $estudiante->save();
            }

            $nueva = Matricula::create([
                'estudiante_id' => $estudiante->id,
                'anio_escolar_id' => $anioId,
                'seccion_id' => $seccionId,
                'tipo' => $tipo,
                'estado' => $estado,
                'fecha_matricula' => $fechaMatricula,
                'observacion' => $observacion,
            ]);

            AuditoriaService::registrar(
                'registrar_matricula',
                $nueva,
                null,
                [
                    'estudiante_id' => (int) $estudiante->id,
                    'anio_escolar_id' => $anioId,
                    'seccion_id' => $seccionId,
                    'tipo' => $tipo,
                    'estado' => $estado,
                    'fecha_matricula' => $fechaMatricula,
                ],
                $observacion,
            );

            return $nueva->load('estudiante.apoderado');
        });

        if ($estado === 'matriculado') {
            $gradoId = isset($datos['grado_id']) && (int) $datos['grado_id'] > 0
                ? (int) $datos['grado_id']
                : (isset($seccionInfo['grado_id']) ? (int) $seccionInfo['grado_id'] : null);

            event(new EstudianteMatriculado(
                matriculaId: (int) $matricula->id,
                estudianteId: (int) $matricula->estudiante_id,
                anioEscolarId: (int) $matricula->anio_escolar_id,
                tipo: (string) $matricula->tipo,
                gradoId: $gradoId,
                especialidadOcupacional: ValidadorIdentificacion::limpiarTexto($datos['especialidad_ocupacional'] ?? null),
                moduloFormativo: ValidadorIdentificacion::limpiarTexto($datos['modulo_formativo'] ?? null),
            ));
        }

        return $matricula;
    }

    /**
     * Edita datos administrativos de una matricula vigente en un anio editable.
     *
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Matricula $matricula, array $datos): Matricula
    {
        $anioId = (int) $matricula->anio_escolar_id;
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se puede editar una matrícula perteneciente a un año escolar cerrado.',
            ]);
        }

        if ($matricula->estado !== 'matriculado') {
            throw ValidationException::withMessages([
                'matricula' => 'Solo se pueden editar matrículas con estado vigente (matriculado).',
            ]);
        }

        $seccionId = isset($datos['seccion_id']) ? (int) $datos['seccion_id'] : (int) $matricula->seccion_id;
        $tipo = isset($datos['tipo']) ? (string) $datos['tipo'] : (string) $matricula->tipo;
        $fechaMatricula = ValidadorIdentificacion::limpiarTexto($datos['fecha_matricula'] ?? null)
            ?? $matricula->fecha_matricula?->toDateString()
            ?? now()->toDateString();
        $observacion = array_key_exists('observacion', $datos)
            ? ValidadorIdentificacion::limpiarTexto($datos['observacion'])
            : $matricula->observacion;

        $this->validarAnioYSeccion($anioId, $seccionId);

        if (! in_array($tipo, self::TIPOS_MATRICULA, true)) {
            throw ValidationException::withMessages([
                'tipo' => 'El tipo de matrícula debe ser nuevo, continuador o traslado.',
            ]);
        }

        return DB::transaction(function () use ($matricula, $seccionId, $tipo, $fechaMatricula, $observacion) {
            $matricula->fill([
                'seccion_id' => $seccionId,
                'tipo' => $tipo,
                'fecha_matricula' => $fechaMatricula,
                'observacion' => $observacion,
            ]);
            $matricula->save();

            return $matricula->fresh('estudiante.apoderado');
        });
    }

    /**
     * @return array<string, mixed>
     */
    private function validarAnioYSeccion(int $anioEscolarId, int $seccionId): array
    {
        $anio = $this->anioEscolarService->obtener($anioEscolarId);
        if ($anio === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado está cerrado y no admite registros.',
            ]);
        }

        $seccionesActivas = $this->anioEscolarService->seccionesDelAnio($anioEscolarId);
        $seccionInfo = collect($seccionesActivas)->first(fn (array $s) => (int) $s['id'] === $seccionId);

        if ($seccionInfo === null) {
            throw ValidationException::withMessages([
                'seccion_id' => 'Seleccione una sección activa válida para el año escolar indicado.',
            ]);
        }

        return $seccionInfo;
    }

    private function asegurarSinMatriculaActivaEnAnio(int $estudianteId, int $anioEscolarId): void
    {
        $duplicada = Matricula::query()
            ->where('estudiante_id', $estudianteId)
            ->where('anio_escolar_id', $anioEscolarId)
            ->where('estado', '<>', 'anulada')
            ->exists();

        if ($duplicada) {
            throw ValidationException::withMessages([
                'estudiante_id' => 'El estudiante ya cuenta con una matrícula activa o registrada en este año escolar.',
            ]);
        }
    }
}

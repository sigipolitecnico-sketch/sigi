<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Contracts\CambioSeccionService;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CambioSeccionMatriculaService implements CambioSeccionService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    public function cambiarSeccion(int $matriculaId, int $nuevaSeccionId, string $motivo, int $usuarioId): void
    {
        $motivoLimpio = trim($motivo);
        if ($motivoLimpio === '') {
            throw ValidationException::withMessages([
                'motivo' => 'El motivo del cambio de sección es obligatorio.',
            ]);
        }

        $matricula = Matricula::query()->find($matriculaId);
        if ($matricula === null) {
            throw ValidationException::withMessages([
                'matricula_id' => 'La matrícula indicada no existe.',
            ]);
        }

        if ($matricula->estado !== 'matriculado') {
            throw ValidationException::withMessages([
                'matricula_id' => 'Solo se puede cambiar de sección una matrícula vigente.',
            ]);
        }

        $anioId = (int) $matricula->anio_escolar_id;
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se puede cambiar la sección en un año escolar cerrado.',
            ]);
        }

        $secciones = $this->anioEscolarService->seccionesPorIds([
            (int) $matricula->seccion_id,
            $nuevaSeccionId,
        ]);

        $actual = $secciones[(int) $matricula->seccion_id] ?? null;
        $nueva = $secciones[$nuevaSeccionId] ?? null;

        if ($actual === null || $nueva === null) {
            throw ValidationException::withMessages([
                'seccion_id' => 'La sección de destino seleccionada no existe.',
            ]);
        }

        if ((int) $nueva['anio_escolar_id'] !== $anioId || ! $nueva['activo']) {
            throw ValidationException::withMessages([
                'seccion_id' => 'La sección de destino debe estar activa y pertenecer al mismo año escolar.',
            ]);
        }

        if ((int) $nueva['grado_id'] !== (int) $actual['grado_id']) {
            throw ValidationException::withMessages([
                'seccion_id' => 'El cambio de sección solo está permitido entre secciones del mismo grado.',
            ]);
        }

        if ((int) $matricula->seccion_id === $nuevaSeccionId) {
            return;
        }

        DB::transaction(function () use ($matricula, $actual, $nueva, $nuevaSeccionId, $motivoLimpio, $usuarioId) {
            $seccionAnteriorId = (int) $matricula->seccion_id;

            $matricula->seccion_id = $nuevaSeccionId;
            if ($usuarioId > 0) {
                $matricula->actualizado_por = $usuarioId;
            }
            $matricula->save();

            AuditoriaService::registrar(
                'cambiar_seccion_matricula',
                $matricula,
                [
                    'seccion_id' => $seccionAnteriorId,
                    'grado' => $actual['grado'],
                    'seccion' => $actual['letra'],
                ],
                [
                    'seccion_id' => $nuevaSeccionId,
                    'grado' => $nueva['grado'],
                    'seccion' => $nueva['letra'],
                ],
                $motivoLimpio,
            );
        });
    }
}

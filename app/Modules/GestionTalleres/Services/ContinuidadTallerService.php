<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Support\EspecialidadesSiagie;
use App\Modules\OficinaMatricula\Events\EstudianteMatriculado;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

final class ContinuidadTallerService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
        private readonly TalleresCatalogoService $talleresCatalogo,
        private readonly GenerarPagosTallerService $generarPagos,
    ) {}

    /**
     * Si el evento trae especialidad ocupacional (nomina oficial SIAGIE), inscribe automaticamente
     * al estudiante en el taller activo correspondiente (si aun no tenia inscripcion en el anio),
     * sincroniza sus cuotas vigentes y asegura el modulo formativo del taller/grado.
     * Si no trae especialidad ocupacional, hereda automaticamente el ultimo taller de anios previos.
     */
    public function procesarMatricula(EstudianteMatriculado $evento): ?InscripcionTaller
    {
        if ($evento->matriculaId <= 0 || $evento->estudianteId <= 0 || $evento->anioEscolarId <= 0) {
            return null;
        }

        if ($this->anioEscolarService->estaCerrado($evento->anioEscolarId)) {
            return null;
        }

        $especialidadTexto = $evento->especialidadOcupacional !== null
            ? trim($evento->especialidadOcupacional)
            : '';

        if ($especialidadTexto !== '') {
            return $this->procesarConEspecialidadSiagie($evento, $especialidadTexto);
        }

        $existente = InscripcionTaller::query()
            ->where('estudiante_id', $evento->estudianteId)
            ->where('anio_escolar_id', $evento->anioEscolarId)
            ->first();

        if ($existente !== null) {
            return $existente;
        }

        $ultima = $this->obtenerUltimaInscripcionPrevia($evento->estudianteId, $evento->anioEscolarId);
        if ($ultima === null) {
            return null;
        }

        $tallerUltimoId = (int) $ultima->taller_id;
        $talleresActivosIds = collect($this->talleresCatalogo->talleresActivos())
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip();

        if (! $talleresActivosIds->has($tallerUltimoId)) {
            return null;
        }

        return DB::transaction(function () use ($evento, $tallerUltimoId, $ultima) {
            $inscripcion = InscripcionTaller::create([
                'matricula_id' => $evento->matriculaId,
                'estudiante_id' => $evento->estudianteId,
                'anio_escolar_id' => $evento->anioEscolarId,
                'taller_id' => $tallerUltimoId,
                'origen' => 'heredado',
                'asignado_por' => null,
                'fecha_asignacion' => now()->toDateString(),
            ]);

            $pagos = $this->generarPagos->sincronizarParaInscripcion($inscripcion);

            AuditoriaService::registrar(
                'heredar_taller_anual',
                $inscripcion,
                null,
                [
                    'matricula_id' => $evento->matriculaId,
                    'estudiante_id' => $evento->estudianteId,
                    'anio_escolar_id' => $evento->anioEscolarId,
                    'taller_id' => $tallerUltimoId,
                    'inscripcion_previa_id' => (int) $ultima->id,
                    'conceptos_generados' => count($pagos),
                ],
                'Continuidad anual automática al matricular estudiante antiguo',
            );

            return $inscripcion;
        });
    }

    private function procesarConEspecialidadSiagie(
        EstudianteMatriculado $evento,
        string $especialidadTexto,
    ): ?InscripcionTaller {
        $existente = InscripcionTaller::query()
            ->where('estudiante_id', $evento->estudianteId)
            ->where('anio_escolar_id', $evento->anioEscolarId)
            ->first();

        $taller = $this->buscarTallerActivoPorEspecialidad($especialidadTexto);
        if ($taller === null) {
            return $existente;
        }

        $tallerId = (int) $taller['id'];
        $moduloTexto = $evento->moduloFormativo !== null ? trim($evento->moduloFormativo) : '';
        $gradoId = (int) ($evento->gradoId ?? 0);

        return DB::transaction(function () use ($evento, $existente, $tallerId, $especialidadTexto, $moduloTexto, $gradoId) {
            $inscripcion = $existente;

            if ($inscripcion === null) {
                $ultima = $this->obtenerUltimaInscripcionPrevia($evento->estudianteId, $evento->anioEscolarId);
                $esMismoTallerPrevio = $ultima !== null && (int) $ultima->taller_id === $tallerId;
                $origen = $esMismoTallerPrevio ? 'heredado' : 'primera_asignacion';

                $usuarioAuthId = Auth::id();
                $asignadoPor = $origen === 'heredado'
                    ? null
                    : (is_numeric($usuarioAuthId) && (int) $usuarioAuthId > 0 ? (int) $usuarioAuthId : null);

                $inscripcion = InscripcionTaller::create([
                    'matricula_id' => $evento->matriculaId,
                    'estudiante_id' => $evento->estudianteId,
                    'anio_escolar_id' => $evento->anioEscolarId,
                    'taller_id' => $tallerId,
                    'origen' => $origen,
                    'asignado_por' => $asignadoPor,
                    'fecha_asignacion' => now()->toDateString(),
                ]);

                $pagos = $this->generarPagos->sincronizarParaInscripcion($inscripcion);

                AuditoriaService::registrar(
                    'asignar_taller_nomina_siagie',
                    $inscripcion,
                    null,
                    [
                        'matricula_id' => $evento->matriculaId,
                        'estudiante_id' => $evento->estudianteId,
                        'anio_escolar_id' => $evento->anioEscolarId,
                        'taller_id' => $tallerId,
                        'origen' => $origen,
                        'especialidad_siagie' => $especialidadTexto,
                        'inscripcion_previa_id' => $ultima !== null ? (int) $ultima->id : null,
                        'conceptos_generados' => count($pagos),
                    ],
                    'Inscripción automática en taller desde nómina oficial SIAGIE',
                );
            }

            if ($moduloTexto !== '' && $gradoId > 0) {
                $this->asegurarModuloFormativo(
                    anioEscolarId: $evento->anioEscolarId,
                    tallerId: $tallerId,
                    gradoId: $gradoId,
                    moduloTexto: $moduloTexto,
                );
            }

            return $inscripcion;
        });
    }

    private function asegurarModuloFormativo(
        int $anioEscolarId,
        int $tallerId,
        int $gradoId,
        string $moduloTexto,
    ): void {
        $gradoExiste = collect($this->anioEscolarService->gradosActivos())
            ->contains(fn (array $g) => (int) $g['id'] === $gradoId);

        if (! $gradoExiste) {
            return;
        }

        $yaExiste = ModuloFormativo::query()
            ->where('anio_escolar_id', $anioEscolarId)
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

        $descripcion = mb_strlen($moduloTexto) > 500 ? $moduloTexto : null;

        ModuloFormativo::create([
            'anio_escolar_id' => $anioEscolarId,
            'taller_id' => $tallerId,
            'grado_id' => $gradoId,
            'nombre' => $nombreCorto,
            'descripcion' => $descripcion,
            'activo' => true,
        ]);
    }

    private function obtenerUltimaInscripcionPrevia(int $estudianteId, int $anioEscolarId): ?InscripcionTaller
    {
        $previas = InscripcionTaller::query()
            ->where('estudiante_id', $estudianteId)
            ->where('anio_escolar_id', '<>', $anioEscolarId)
            ->get();

        if ($previas->isEmpty()) {
            return null;
        }

        $mapaAnios = collect($this->anioEscolarService->listarAnios())
            ->mapWithKeys(fn (array $a) => [(int) $a['id'] => (int) $a['anio']]);

        $anioDestinoNumero = $mapaAnios->get($anioEscolarId);

        /** @var InscripcionTaller|null $ultima */
        $ultima = $previas
            ->filter(function (InscripcionTaller $ins) use ($mapaAnios, $anioDestinoNumero) {
                if ($anioDestinoNumero === null) {
                    return true;
                }
                $anioIns = $mapaAnios->get((int) $ins->anio_escolar_id);

                return $anioIns === null || $anioIns < $anioDestinoNumero;
            })
            ->sortByDesc(function (InscripcionTaller $ins) use ($mapaAnios) {
                $anioNum = (int) ($mapaAnios->get((int) $ins->anio_escolar_id) ?? 0);

                return $anioNum * 1000000 + (int) $ins->id;
            })
            ->values()
            ->first();

        return $ultima;
    }

    /**
     * @return array{id:int, codigo:string, nombre:string}|null
     */
    private function buscarTallerActivoPorEspecialidad(string $especialidadTexto): ?array
    {
        return EspecialidadesSiagie::buscar($especialidadTexto, $this->talleresCatalogo->talleresActivos());
    }
}

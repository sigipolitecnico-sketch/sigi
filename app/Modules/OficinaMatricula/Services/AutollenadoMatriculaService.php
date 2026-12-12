<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Database\Eloquent\Collection;

/**
 * Autollenado de "Nueva matrícula": busca por N.º de documento (DNI/CE/pasaporte/otro) o
 * por código SIAGIE (coincidencia EXACTA) un estudiante ya registrado en SIGI y devuelve sus
 * datos y los de su apoderado, con grado y sección sugeridos para el año de destino.
 * No consulta RENIEC ni servicios externos. Reemplaza a la antigua Ratificación (dic. 2026).
 */
final class AutollenadoMatriculaService
{
    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    /**
     * @return array{encontrado: bool, error: ?string, estudiante: ?array<string, mixed>}
     */
    public function buscar(?string $numeroDocumento, ?string $codigoSiagie, int $anioDestinoId): array
    {
        $doc = strtoupper(preg_replace('/\s+/', '', (string) $numeroDocumento) ?? '');
        $siagie = preg_replace('/\D+/', '', (string) $codigoSiagie) ?? '';

        $porDocumento = $doc !== '' ? $this->buscarPor(fn ($q) => $q->whereRaw('UPPER(numero_documento) = ?', [$doc])) : null;
        $porSiagie = strlen($siagie) === 14 ? $this->buscarPor(fn ($q) => $q->where('codigo_siagie', $siagie)) : null;

        if ($porDocumento !== null && $porSiagie !== null && $porDocumento->id !== $porSiagie->id) {
            return [
                'encontrado' => false,
                'error' => 'El documento y el código SIAGIE pertenecen a dos estudiantes distintos. Revise los datos.',
                'estudiante' => null,
            ];
        }

        $estudiante = $porDocumento ?? $porSiagie;
        if ($estudiante === null) {
            return ['encontrado' => false, 'error' => null, 'estudiante' => null];
        }

        return [
            'encontrado' => true,
            'error' => null,
            'estudiante' => $this->describir(new Collection([$estudiante]), $anioDestinoId)[0],
        ];
    }

    private function buscarPor(callable $filtro): ?Estudiante
    {
        $q = Estudiante::query()->with([
            'apoderado',
            'matriculas' => fn ($m) => $m->where('estado', '<>', 'anulada')->orderByDesc('id'),
        ]);
        $filtro($q);

        return $q->first();
    }

    /**
     * @param  Collection<int, Estudiante>  $estudiantes
     * @return list<array<string, mixed>>
     */
    private function describir(Collection $estudiantes, int $anioDestinoId): array
    {
        $todosSeccionIds = $estudiantes
            ->flatMap(fn (Estudiante $e) => $e->matriculas->pluck('seccion_id'))
            ->map(fn ($id) => (int) $id)
            ->unique()
            ->values()
            ->all();

        $mapaSecciones = $this->anioEscolarService->seccionesPorIds($todosSeccionIds);
        $seccionesDestino = $anioDestinoId > 0
            ? $this->anioEscolarService->seccionesDelAnio($anioDestinoId)
            : [];

        return $estudiantes->map(function (Estudiante $e) use ($anioDestinoId, $mapaSecciones, $seccionesDestino): array {
            $matriculaEnAnioDestino = $e->matriculas
                ->first(fn (Matricula $m) => (int) $m->anio_escolar_id === $anioDestinoId);

            $anteriores = $e->matriculas
                ->filter(fn (Matricula $m) => (int) $m->anio_escolar_id !== $anioDestinoId)
                ->sortByDesc(function (Matricula $m) use ($mapaSecciones) {
                    $sec = $mapaSecciones[(int) $m->seccion_id] ?? null;

                    return ($sec['anio'] ?? 0) * 1000000 + (int) $m->id;
                })
                ->values();

            /** @var Matricula|null $ultima */
            $ultima = $anteriores->first();
            $secUltima = $ultima !== null ? ($mapaSecciones[(int) $ultima->seccion_id] ?? null) : null;

            $gradoSugeridoNumero = $secUltima !== null
                ? min(5, ((int) $secUltima['grado_numero']) + 1)
                : 1;

            $letraPrev = $secUltima['letra'] ?? null;
            $seccionSugerida = collect($seccionesDestino)->first(
                fn (array $s) => (int) $s['grado_numero'] === $gradoSugeridoNumero
                    && ($letraPrev === null || $s['letra'] === $letraPrev),
            ) ?? collect($seccionesDestino)->first(
                fn (array $s) => (int) $s['grado_numero'] === $gradoSugeridoNumero,
            );

            $secActualDestino = $matriculaEnAnioDestino !== null
                ? ($mapaSecciones[(int) $matriculaEnAnioDestino->seccion_id] ?? null)
                : null;

            return [
                'id' => (int) $e->id,
                'nombre_completo' => $e->nombreCompleto(),
                'apellido_paterno' => $e->apellido_paterno,
                'apellido_materno' => $e->apellido_materno,
                'nombres' => $e->nombres,
                'tipo_documento' => $e->tipo_documento,
                'numero_documento' => $e->numero_documento,
                'codigo_siagie' => $e->codigo_siagie,
                'direccion' => $e->direccion,
                'estado' => $e->estado,
                'apoderado' => $e->apoderado ? [
                    'id' => (int) $e->apoderado->id,
                    'nombre_completo' => $e->apoderado->nombreCompleto(),
                    'apellidos' => $e->apoderado->apellidos,
                    'nombres' => $e->apoderado->nombres,
                    'tipo_documento' => $e->apoderado->tipo_documento,
                    'numero_documento' => $e->apoderado->numero_documento,
                    'telefono' => $e->apoderado->telefono,
                ] : null,
                'ultima_matricula' => $ultima !== null ? [
                    'id' => (int) $ultima->id,
                    'anio' => $secUltima['anio'] ?? null,
                    'grado' => $secUltima['grado'] ?? '',
                    'grado_numero' => $secUltima['grado_numero'] ?? null,
                    'letra' => $secUltima['letra'] ?? '',
                    'estado' => $ultima->estado,
                ] : null,
                'ya_matriculado_en_anio' => $matriculaEnAnioDestino !== null,
                'matricula_actual' => $matriculaEnAnioDestino !== null ? [
                    'id' => (int) $matriculaEnAnioDestino->id,
                    'grado' => $secActualDestino['grado'] ?? '',
                    'letra' => $secActualDestino['letra'] ?? '',
                    'estado' => $matriculaEnAnioDestino->estado,
                ] : null,
                'grado_sugerido_numero' => $gradoSugeridoNumero,
                // Cursó 5to en un año anterior: si no repite, ya egresó (solo es un aviso).
                'curso_quinto' => $secUltima !== null && (int) $secUltima['grado_numero'] === 5,
                'seccion_sugerida_id' => $seccionSugerida ? (int) $seccionSugerida['id'] : null,
            ];
        })->values()->all();
    }
}

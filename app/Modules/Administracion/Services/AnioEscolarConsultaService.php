<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Models\AnioEscolar;
use Illuminate\Support\Facades\DB;

final class AnioEscolarConsultaService implements AnioEscolarService
{
    public function anioActivo(): array
    {
        $activo = AnioEscolar::query()->where('estado', 'activo')->first()
            ?? AnioEscolar::query()->orderByDesc('anio')->first();

        if ($activo === null) {
            return ['id' => 0, 'anio' => (int) date('Y'), 'estado' => 'planificado'];
        }

        return [
            'id' => (int) $activo->id,
            'anio' => (int) $activo->anio,
            'estado' => (string) $activo->estado,
        ];
    }

    public function obtener(int $anioEscolarId): ?array
    {
        $anio = AnioEscolar::query()->find($anioEscolarId);

        if ($anio === null) {
            return null;
        }

        return [
            'id' => (int) $anio->id,
            'anio' => (int) $anio->anio,
            'estado' => (string) $anio->estado,
        ];
    }

    public function estaCerrado(int $anioEscolarId): bool
    {
        if ($anioEscolarId <= 0) {
            return false;
        }

        return AnioEscolar::query()
            ->whereKey($anioEscolarId)
            ->where('estado', 'cerrado')
            ->exists();
    }

    public function listarAnios(): array
    {
        return AnioEscolar::query()
            ->orderByDesc('anio')
            ->get(['id', 'anio', 'estado'])
            ->map(fn (AnioEscolar $a) => [
                'id' => (int) $a->id,
                'anio' => (int) $a->anio,
                'estado' => (string) $a->estado,
            ])
            ->values()
            ->all();
    }

    public function gradosActivos(): array
    {
        return DB::table('grados')
            ->where('activo', true)
            ->orderBy('numero')
            ->get(['id', 'numero', 'nombre'])
            ->map(fn ($g) => [
                'id' => (int) $g->id,
                'numero' => (int) $g->numero,
                'nombre' => (string) $g->nombre,
            ])
            ->values()
            ->all();
    }

    public function seccionesDelAnio(int $anioEscolarId): array
    {
        return DB::table('secciones')
            ->join('grados', 'grados.id', '=', 'secciones.grado_id')
            ->where('secciones.anio_escolar_id', $anioEscolarId)
            ->where('secciones.activo', true)
            ->where('grados.activo', true)
            ->orderBy('grados.numero')
            ->orderBy('secciones.letra')
            ->get([
                'secciones.id',
                'secciones.grado_id',
                'grados.numero as grado_numero',
                'grados.nombre as grado',
                'secciones.letra',
            ])
            ->map(fn ($fila) => [
                'id' => (int) $fila->id,
                'grado_id' => (int) $fila->grado_id,
                'grado_numero' => (int) $fila->grado_numero,
                'grado' => (string) $fila->grado,
                'letra' => (string) $fila->letra,
            ])
            ->all();
    }

    public function seccionesPorIds(array $seccionIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $seccionIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return DB::table('secciones')
            ->join('grados', 'grados.id', '=', 'secciones.grado_id')
            ->join('anios_escolares', 'anios_escolares.id', '=', 'secciones.anio_escolar_id')
            ->whereIn('secciones.id', $ids)
            ->get([
                'secciones.id',
                'secciones.anio_escolar_id',
                'anios_escolares.anio',
                'secciones.grado_id',
                'grados.numero as grado_numero',
                'grados.nombre as grado',
                'secciones.letra',
                'secciones.activo',
            ])
            ->mapWithKeys(fn ($fila) => [
                (int) $fila->id => [
                    'id' => (int) $fila->id,
                    'anio_escolar_id' => (int) $fila->anio_escolar_id,
                    'anio' => (int) $fila->anio,
                    'grado_id' => (int) $fila->grado_id,
                    'grado_numero' => (int) $fila->grado_numero,
                    'grado' => (string) $fila->grado,
                    'letra' => (string) $fila->letra,
                    'activo' => (bool) $fila->activo,
                ],
            ])
            ->all();
    }
}

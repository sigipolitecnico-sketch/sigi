<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\Administracion\Models\Taller;
use Illuminate\Support\Facades\DB;

final class TalleresCatalogoConsultaService implements TalleresCatalogoService
{
    public function talleresActivos(): array
    {
        return Taller::query()
            ->where('activo', true)
            ->orderBy('nombre')
            ->get(['id', 'codigo', 'nombre'])
            ->map(fn (Taller $taller) => [
                'id' => (int) $taller->id,
                'codigo' => (string) $taller->codigo,
                'nombre' => (string) $taller->nombre,
            ])
            ->values()
            ->all();
    }

    public function talleresDeJefe(int $usuarioId, int $anioEscolarId): array
    {
        if ($usuarioId <= 0 || $anioEscolarId <= 0) {
            return [];
        }

        return DB::table('asignaciones_jefe_taller')
            ->join('talleres', 'talleres.id', '=', 'asignaciones_jefe_taller.taller_id')
            ->where('asignaciones_jefe_taller.usuario_id', $usuarioId)
            ->where('asignaciones_jefe_taller.anio_escolar_id', $anioEscolarId)
            ->whereNull('asignaciones_jefe_taller.fecha_fin')
            ->where('talleres.activo', true)
            ->orderBy('talleres.nombre')
            ->pluck('talleres.id')
            ->map(fn ($id) => (int) $id)
            ->values()
            ->all();
    }

    public function talleresPorIds(array $tallerIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $tallerIds), fn (int $id) => $id > 0)));
        if ($ids === []) {
            return [];
        }

        return Taller::query()
            ->whereIn('id', $ids)
            ->get(['id', 'codigo', 'nombre', 'activo'])
            ->mapWithKeys(fn (Taller $t) => [
                (int) $t->id => [
                    'id' => (int) $t->id,
                    'codigo' => (string) $t->codigo,
                    'nombre' => (string) $t->nombre,
                    'activo' => (bool) $t->activo,
                ],
            ])
            ->all();
    }
}

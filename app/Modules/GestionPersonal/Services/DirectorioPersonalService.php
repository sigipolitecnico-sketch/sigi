<?php

namespace App\Modules\GestionPersonal\Services;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class DirectorioPersonalService
{
    /**
     * @param  array{buscar?: ?string, estado?: ?string, condicion?: ?string}  $filtros
     */
    public function listar(array $filtros, int $porPagina = 15): LengthAwarePaginator
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $estado = (string) ($filtros['estado'] ?? 'todos');
        $condicion = (string) ($filtros['condicion'] ?? 'todas');

        return Personal::query()
            ->with(['areasCursosActivos'])
            ->when($buscar !== '', function ($q) use ($buscar) {
                $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $buscar).'%';

                $q->where(function ($sub) use ($patron) {
                    $sub->whereRaw('dni::text ILIKE ?', [$patron])
                        ->orWhere('apellido_paterno', 'ILIKE', $patron)
                        ->orWhere('apellido_materno', 'ILIKE', $patron)
                        ->orWhere('nombres', 'ILIKE', $patron)
                        ->orWhere('cargo', 'ILIKE', $patron)
                        ->orWhere('especialidad', 'ILIKE', $patron)
                        ->orWhereRaw(
                            "(COALESCE(apellido_paterno, '') || ' ' || COALESCE(apellido_materno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
                            [$patron],
                        )
                        ->orWhereRaw(
                            "(COALESCE(apellido_paterno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
                            [$patron],
                        );
                });
            })
            ->when($estado === 'activos', fn ($q) => $q->where('activo', true))
            ->when($estado === 'inactivos', fn ($q) => $q->where('activo', false))
            ->when(
                in_array($condicion, ['nombrado', 'contratado'], true),
                fn ($q) => $q->where('condicion_laboral', $condicion),
            )
            ->orderByDesc('activo')
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombres')
            ->paginate($porPagina)
            ->withQueryString();
    }

    /**
     * @return array{total_activos: int, nombrados_activos: int, contratados_activos: int, sin_dni_activos: int, inactivos: int}
     */
    public function metricas(): array
    {
        $activos = Personal::query()->where('activo', true);

        return [
            'total_activos' => (clone $activos)->count(),
            'nombrados_activos' => (clone $activos)->where('condicion_laboral', 'nombrado')->count(),
            'contratados_activos' => (clone $activos)->where('condicion_laboral', 'contratado')->count(),
            'sin_dni_activos' => (clone $activos)->whereNull('dni')->count(),
            'inactivos' => Personal::query()->where('activo', false)->count(),
        ];
    }
}

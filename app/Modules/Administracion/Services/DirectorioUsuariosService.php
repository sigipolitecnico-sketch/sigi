<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\HistorialRolUsuario;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

final class DirectorioUsuariosService
{
    /**
     * @param  array{buscar?:?string, estado?:?string, rol?:?string}  $filtros
     */
    public function listar(array $filtros = [], int $porPagina = 15): LengthAwarePaginator
    {
        $buscar = trim((string) ($filtros['buscar'] ?? ''));
        $estado = (string) ($filtros['estado'] ?? 'todos');
        $rol = (string) ($filtros['rol'] ?? 'todos');

        $paginador = Usuario::query()
            ->with([
                'roles:id,name',
                'historialRoles' => fn ($q) => $q
                    ->with(['asignadoPorUsuario:id,usuario', 'retiradoPorUsuario:id,usuario'])
                    ->orderByDesc('fecha_inicio')
                    ->orderByDesc('id'),
            ])
            ->when($buscar !== '', function ($q) use ($buscar) {
                $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $buscar).'%';

                $q->where(fn ($sub) => $sub->where('usuario', 'ILIKE', $patron)->orWhere('nombre_encargado', 'ILIKE', $patron));
            })
            ->when($estado === 'activos', fn ($q) => $q->where('activo', true)->whereNull('bloqueado_en'))
            ->when($estado === 'bloqueados', fn ($q) => $q->where(fn ($s) => $s->whereNotNull('bloqueado_en')->orWhere('activo', false)))
            ->when($estado === 'sin_roles', fn ($q) => $q->doesntHave('roles'))
            ->when($rol !== 'todos' && array_key_exists($rol, Permisos::ROLES), function ($q) use ($rol) {
                $q->whereHas('roles', fn ($r) => $r->where('name', $rol));
            })
            ->orderByDesc('id')
            ->paginate($porPagina)
            ->withQueryString();

        return $paginador->through(function (Usuario $u) {
            $rolesCodigos = $u->roles->pluck('name')->values()->all();

            return [
                'id' => (int) $u->id,
                'nombre_encargado' => (string) ($u->nombre_encargado ?? $u->usuario),
                'usuario' => (string) $u->usuario,
                'activo' => (bool) $u->activo,
                'bloqueado_en' => $u->bloqueado_en?->format('Y-m-d H:i'),
                'motivo_bloqueo' => $u->motivo_bloqueo,
                'ultimo_acceso_en' => $u->ultimo_acceso_en?->format('Y-m-d H:i'),
                'cierre_forzado_en' => $u->cierre_forzado_en?->format('Y-m-d H:i'),
                'roles' => array_map(fn (string $codigo) => [
                    'codigo' => $codigo,
                    'nombre' => Permisos::ROLES[$codigo] ?? $codigo,
                ], $rolesCodigos),
                'historial_roles' => $u->historialRoles->map(fn (HistorialRolUsuario $h) => [
                    'id' => (int) $h->id,
                    'rol' => (string) $h->rol,
                    'rol_nombre' => Permisos::ROLES[$h->rol] ?? $h->rol,
                    'fecha_inicio' => $h->fecha_inicio?->format('Y-m-d H:i'),
                    'fecha_fin' => $h->fecha_fin?->format('Y-m-d H:i'),
                    'asignado_por' => $h->asignadoPorUsuario?->usuario,
                    'retirado_por' => $h->retiradoPorUsuario?->usuario,
                    'motivo_retiro' => $h->motivo_retiro,
                ])->values()->all(),
            ];
        });
    }

    /**
     * @return array{total:int, activos:int, bloqueados:int, sin_roles:int}
     */
    public function metricas(): array
    {
        return [
            'total' => Usuario::query()->count(),
            'activos' => Usuario::query()->where('activo', true)->whereNull('bloqueado_en')->has('roles')->count(),
            'bloqueados' => Usuario::query()->where(fn ($q) => $q->whereNotNull('bloqueado_en')->orWhere('activo', false))->count(),
            'sin_roles' => Usuario::query()->doesntHave('roles')->count(),
        ];
    }
}

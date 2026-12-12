<?php

namespace App\Modules\GestionTalleres\Services;

use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;

final class AccesoTalleresService
{
    public function __construct(
        private readonly TalleresCatalogoService $talleresCatalogo,
    ) {}

    /**
     * Devuelve la lista de talleres visibles para el usuario segun su rol_activo en el anio indicado.
     *
     * @return list<array{id:int, codigo:string, nombre:string, activo:bool}>
     */
    public function talleresVisibles(Authorizable&Authenticatable $usuario, int $anioEscolarId): array
    {
        if ($usuario->can('talleres.ver_todos')) {
            $activos = $this->talleresCatalogo->talleresActivos();
            $mapa = [];
            foreach ($activos as $t) {
                $mapa[(int) $t['id']] = [
                    'id' => (int) $t['id'],
                    'codigo' => (string) $t['codigo'],
                    'nombre' => (string) $t['nombre'],
                    'activo' => true,
                ];
            }

            if ($anioEscolarId > 0) {
                $idsUsados = array_values(array_unique(array_merge(
                    InscripcionTaller::query()->where('anio_escolar_id', $anioEscolarId)->distinct()->pluck('taller_id')->map(fn ($id) => (int) $id)->all(),
                    ConceptoPago::query()->where('anio_escolar_id', $anioEscolarId)->distinct()->pluck('taller_id')->map(fn ($id) => (int) $id)->all(),
                    ModuloFormativo::query()->where('anio_escolar_id', $anioEscolarId)->distinct()->pluck('taller_id')->map(fn ($id) => (int) $id)->all(),
                )));

                $faltantes = array_values(array_filter($idsUsados, fn (int $id) => ! isset($mapa[$id])));
                if ($faltantes !== []) {
                    foreach ($this->talleresCatalogo->talleresPorIds($faltantes) as $id => $info) {
                        $mapa[(int) $id] = $info;
                    }
                }
            }

            return collect($mapa)
                ->sortBy(fn (array $t) => mb_strtolower($t['nombre']))
                ->values()
                ->all();
        }

        if ($usuario->can('talleres.ver_asignados')) {
            $ids = $this->talleresCatalogo->talleresDeJefe((int) $usuario->getAuthIdentifier(), $anioEscolarId);
            if ($ids === []) {
                return [];
            }

            $porIds = $this->talleresCatalogo->talleresPorIds($ids);

            return collect($porIds)
                ->sortBy(fn (array $t) => mb_strtolower($t['nombre']))
                ->values()
                ->all();
        }

        return [];
    }

    /**
     * @return list<int>
     */
    public function talleresVisiblesIds(Authorizable&Authenticatable $usuario, int $anioEscolarId): array
    {
        return array_values(array_map(
            fn (array $t) => (int) $t['id'],
            $this->talleresVisibles($usuario, $anioEscolarId),
        ));
    }

    public function puedeAccederATaller(Authorizable&Authenticatable $usuario, int $tallerId, int $anioEscolarId): bool
    {
        if ($tallerId <= 0 || $anioEscolarId <= 0) {
            return false;
        }

        return in_array($tallerId, $this->talleresVisiblesIds($usuario, $anioEscolarId), true);
    }
}

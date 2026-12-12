<?php

namespace App\Modules\GestionPersonal\Services;

use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Models\PersonalAreaCurso;
use Illuminate\Support\Facades\DB;

final class CargaHorariaPersonalService
{
    /**
     * Sincroniza areas/cursos de un trabajador sin borrado fisico:
     *  - Actualiza/reactiva filas existentes por id o coincidencia inactiva.
     *  - Crea nuevas filas activas.
     *  - Desactiva (activo = false) las filas vigentes omitidas.
     *  - Recalcula y guarda total_horas en personal.
     *
     * @param  list<array{id?: ?int, nombre: string, horas: int}>  $items
     */
    public function sincronizar(Personal $personal, array $items): Personal
    {
        return DB::transaction(function () use ($personal, $items) {
            $existentes = PersonalAreaCurso::query()
                ->where('personal_id', $personal->id)
                ->orderBy('id')
                ->get();

            $idsConservados = [];

            foreach ($items as $item) {
                $nombre = trim((string) ($item['nombre'] ?? ''));
                if ($nombre === '') {
                    continue;
                }

                $horas = max(0, (int) ($item['horas'] ?? 0));
                $idEnviado = isset($item['id']) && $item['id'] !== null ? (int) $item['id'] : null;

                /** @var PersonalAreaCurso|null $registro */
                $registro = null;

                if ($idEnviado !== null) {
                    $registro = $existentes->firstWhere('id', $idEnviado);
                }

                if ($registro === null) {
                    $registro = $existentes->first(function (PersonalAreaCurso $fila) use ($nombre, $idsConservados) {
                        return ! in_array($fila->id, $idsConservados, true)
                            && ! $fila->activo
                            && mb_strtolower(trim($fila->nombre)) === mb_strtolower($nombre);
                    });
                }

                if ($registro !== null) {
                    $registro->fill([
                        'nombre' => $nombre,
                        'horas' => $horas,
                        'activo' => true,
                    ]);
                    if ($registro->isDirty()) {
                        $registro->save();
                    }
                    $idsConservados[] = (int) $registro->id;
                } else {
                    $nuevo = PersonalAreaCurso::create([
                        'personal_id' => $personal->id,
                        'nombre' => $nombre,
                        'horas' => $horas,
                        'activo' => true,
                    ]);
                    $idsConservados[] = (int) $nuevo->id;
                }
            }

            foreach ($existentes as $fila) {
                if ($fila->activo && ! in_array((int) $fila->id, $idsConservados, true)) {
                    $fila->update(['activo' => false]);
                }
            }

            return $this->recalcularTotalHoras($personal);
        });
    }

    public function recalcularTotalHoras(Personal $personal): Personal
    {
        $suma = (int) PersonalAreaCurso::query()
            ->where('personal_id', $personal->id)
            ->where('activo', true)
            ->sum('horas');

        if ((int) $personal->total_horas !== $suma) {
            $personal->update(['total_horas' => $suma]);
        }

        return $personal->fresh(['areasCursosActivos']) ?? $personal;
    }
}

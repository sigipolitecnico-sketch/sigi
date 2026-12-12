<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\Taller;
use Illuminate\Validation\ValidationException;

final class CatalogoTalleresService
{
    /**
     * @return list<array{id:int, codigo:string, nombre:string, activo:bool, asignaciones_historicas_count:int}>
     */
    public function listar(): array
    {
        return Taller::query()
            ->withCount('asignacionesJefe as asignaciones_historicas_count')
            ->orderBy('nombre')
            ->get()
            ->map(fn (Taller $t) => [
                'id' => (int) $t->id,
                'codigo' => (string) $t->codigo,
                'nombre' => (string) $t->nombre,
                'activo' => (bool) $t->activo,
                'asignaciones_historicas_count' => (int) $t->asignaciones_historicas_count,
            ])
            ->values()
            ->all();
    }

    public function crear(string $codigo, string $nombre): Taller
    {
        $codigoLimpio = strtoupper(trim($codigo));
        $nombreLimpio = trim($nombre);

        if (Taller::query()->where('codigo', $codigoLimpio)->exists()) {
            throw ValidationException::withMessages([
                'codigo' => "El código de taller {$codigoLimpio} ya se encuentra registrado.",
            ]);
        }

        return Taller::create([
            'codigo' => $codigoLimpio,
            'nombre' => $nombreLimpio,
            'activo' => true,
        ]);
    }

    public function actualizar(Taller $taller, string $codigo, string $nombre, bool $activo): Taller
    {
        $codigoLimpio = strtoupper(trim($codigo));
        $nombreLimpio = trim($nombre);

        $duplicado = Taller::query()
            ->where('codigo', $codigoLimpio)
            ->whereKeyNot($taller->id)
            ->exists();

        if ($duplicado) {
            throw ValidationException::withMessages([
                'codigo' => "Ya existe otro taller con el código {$codigoLimpio}.",
            ]);
        }

        $taller->fill([
            'codigo' => $codigoLimpio,
            'nombre' => $nombreLimpio,
            'activo' => $activo,
        ]);
        $taller->save();

        return $taller->fresh();
    }

    public function cambiarEstado(Taller $taller, bool $activo): Taller
    {
        $taller->fill(['activo' => $activo]);
        $taller->save();

        return $taller->fresh();
    }
}

<?php

namespace App\Modules\GestionPersonal\Services;

use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\GestionPersonal\Models\Personal;

final class PersonalConsultaService implements PersonalLookupService
{
    /**
     * @return list<array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}>
     */
    public function buscar(string $texto, bool $soloActivos = true): array
    {
        $termino = trim($texto);

        $consulta = Personal::query()
            ->when($soloActivos, fn ($q) => $q->where('activo', true))
            ->when($termino !== '', function ($q) use ($termino) {
                $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $termino).'%';

                $q->where(function ($sub) use ($patron) {
                    $sub->whereRaw('dni::text ILIKE ?', [$patron])
                        ->orWhere('apellido_paterno', 'ILIKE', $patron)
                        ->orWhere('apellido_materno', 'ILIKE', $patron)
                        ->orWhere('nombres', 'ILIKE', $patron)
                        ->orWhereRaw(
                            "(COALESCE(apellido_paterno, '') || ' ' || COALESCE(apellido_materno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
                            [$patron],
                        )
                        ->orWhereRaw(
                            "(COALESCE(nombres, '') || ' ' || COALESCE(apellido_paterno, '') || ' ' || COALESCE(apellido_materno, '')) ILIKE ?",
                            [$patron],
                        )
                        ->orWhereRaw(
                            "(COALESCE(apellido_paterno, '') || ' ' || COALESCE(nombres, '')) ILIKE ?",
                            [$patron],
                        )
                        ->orWhereRaw(
                            "(COALESCE(nombres, '') || ' ' || COALESCE(apellido_paterno, '')) ILIKE ?",
                            [$patron],
                        );
                });
            })
            ->orderBy('apellido_paterno')
            ->orderBy('apellido_materno')
            ->orderBy('nombres')
            ->limit(30)
            ->get(['id', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'cargo', 'activo']);

        return $consulta
            ->map(fn (Personal $persona) => $this->mapear($persona))
            ->values()
            ->all();
    }

    public function obtener(int $personalId): ?array
    {
        $persona = Personal::query()
            ->find($personalId, ['id', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'cargo', 'activo']);

        return $persona !== null ? $this->mapear($persona) : null;
    }

    public function obtenerFichaDetallada(int $personalId): ?array
    {
        $persona = Personal::query()
            ->find($personalId, ['id', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'cargo', 'activo']);

        if ($persona === null) {
            return null;
        }

        return [
            'id' => (int) $persona->id,
            'nombres' => (string) $persona->nombres,
            'apellido_paterno' => (string) $persona->apellido_paterno,
            'apellido_materno' => $persona->apellido_materno,
            'dni' => $persona->dni,
            'cargo' => $persona->cargo,
            'activo' => (bool) $persona->activo,
        ];
    }

    public function obtenerPorIds(array $personalIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $personalIds)));
        if ($ids === []) {
            return [];
        }

        return Personal::query()
            ->whereIn('id', $ids)
            ->get(['id', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'cargo', 'activo'])
            ->mapWithKeys(fn (Personal $persona) => [(int) $persona->id => $this->mapear($persona)])
            ->all();
    }

    public function buscarPorDni(string $dni): ?array
    {
        $limpio = trim($dni);
        if ($limpio === '') {
            return null;
        }

        $persona = Personal::query()
            ->where('dni', $limpio)
            ->first(['id', 'nombres', 'apellido_paterno', 'apellido_materno', 'dni', 'cargo', 'activo']);

        return $persona !== null ? $this->mapear($persona) : null;
    }

    public function asegurarFichaInicial(array $datos): array
    {
        $dni = isset($datos['dni']) && trim((string) $datos['dni']) !== '' ? trim((string) $datos['dni']) : null;

        if ($dni !== null) {
            $existente = Personal::query()->where('dni', $dni)->first();
            if ($existente !== null) {
                return $this->mapear($existente);
            }
        }

        $nueva = Personal::create([
            'nombres' => trim($datos['nombres']),
            'apellido_paterno' => trim($datos['apellido_paterno']),
            'apellido_materno' => isset($datos['apellido_materno']) && trim((string) $datos['apellido_materno']) !== ''
                ? trim((string) $datos['apellido_materno'])
                : null,
            'dni' => $dni,
            'cargo' => isset($datos['cargo']) && trim((string) $datos['cargo']) !== ''
                ? trim((string) $datos['cargo'])
                : 'Administrador del Sistema',
            'activo' => true,
        ]);

        return $this->mapear($nueva);
    }

    public function existe(int $personalId): bool
    {
        return Personal::query()->whereKey($personalId)->exists();
    }

    public function estaActivo(int $personalId): bool
    {
        return Personal::query()
            ->whereKey($personalId)
            ->where('activo', true)
            ->exists();
    }

    /**
     * @return array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}
     */
    private function mapear(Personal $persona): array
    {
        return [
            'id' => (int) $persona->id,
            'nombre_completo' => $persona->nombreCompleto(),
            'dni' => $persona->dni,
            'cargo' => $persona->cargo,
            'activo' => (bool) $persona->activo,
        ];
    }
}

<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class EstructuraAcademicaService
{
    /**
     * @return array{
     *   grados: list<array{id:int, numero:int, nombre:string, activo:bool}>,
     *   secciones: list<array{id:int, anio_escolar_id:int, grado_id:int, grado_numero:int, grado_nombre:string, letra:string, activo:bool}>
     * }
     */
    public function obtenerEstructura(int $anioEscolarId): array
    {
        $grados = Grado::query()
            ->orderBy('numero')
            ->get(['id', 'numero', 'nombre', 'activo'])
            ->map(fn (Grado $g) => [
                'id' => (int) $g->id,
                'numero' => (int) $g->numero,
                'nombre' => (string) $g->nombre,
                'activo' => (bool) $g->activo,
            ])
            ->values()
            ->all();

        $secciones = [];
        if ($anioEscolarId > 0) {
            $secciones = Seccion::query()
                ->with('grado:id,numero,nombre')
                ->where('anio_escolar_id', $anioEscolarId)
                ->get()
                ->sortBy(fn (Seccion $s) => sprintf('%02d-%s', $s->grado?->numero ?? 0, $s->letra))
                ->map(fn (Seccion $s) => [
                    'id' => (int) $s->id,
                    'anio_escolar_id' => (int) $s->anio_escolar_id,
                    'grado_id' => (int) $s->grado_id,
                    'grado_numero' => (int) ($s->grado?->numero ?? 0),
                    'grado_nombre' => (string) ($s->grado?->nombre ?? ''),
                    'letra' => (string) $s->letra,
                    'activo' => (bool) $s->activo,
                ])
                ->values()
                ->all();
        }

        return [
            'grados' => $grados,
            'secciones' => $secciones,
        ];
    }

    public function actualizarGrado(Grado $grado, string $nombre, bool $activo): Grado
    {
        $grado->fill([
            'nombre' => trim($nombre),
            'activo' => $activo,
        ]);
        $grado->save();

        return $grado->fresh();
    }

    public function crearSeccion(int $anioEscolarId, int $gradoId, string $letra): Seccion
    {
        $anio = $this->asegurarAnioEditable($anioEscolarId);
        $letraNormalizada = $this->normalizarLetra($letra);

        if (! Grado::query()->whereKey($gradoId)->exists()) {
            throw ValidationException::withMessages([
                'grado_id' => 'El grado seleccionado no existe.',
            ]);
        }

        $existe = Seccion::query()
            ->where('anio_escolar_id', $anio->id)
            ->where('grado_id', $gradoId)
            ->where('letra', $letraNormalizada)
            ->exists();

        if ($existe) {
            throw ValidationException::withMessages([
                'letra' => "La sección {$letraNormalizada} ya existe en este grado para el año {$anio->anio}.",
            ]);
        }

        return Seccion::create([
            'anio_escolar_id' => $anio->id,
            'grado_id' => $gradoId,
            'letra' => $letraNormalizada,
            'activo' => true,
        ]);
    }

    public function actualizarSeccion(Seccion $seccion, string $letra, bool $activo): Seccion
    {
        $this->asegurarAnioEditable((int) $seccion->anio_escolar_id);
        $letraNormalizada = $this->normalizarLetra($letra);

        $duplicada = Seccion::query()
            ->where('anio_escolar_id', $seccion->anio_escolar_id)
            ->where('grado_id', $seccion->grado_id)
            ->where('letra', $letraNormalizada)
            ->whereKeyNot($seccion->id)
            ->exists();

        if ($duplicada) {
            throw ValidationException::withMessages([
                'letra' => "Ya existe otra sección con la letra {$letraNormalizada} en ese grado y año.",
            ]);
        }

        $seccion->fill([
            'letra' => $letraNormalizada,
            'activo' => $activo,
        ]);
        $seccion->save();

        return $seccion->fresh();
    }

    public function generarLoteSecciones(int $anioEscolarId, string $letraHasta = 'G', ?int $gradoId = null): int
    {
        $anio = $this->asegurarAnioEditable($anioEscolarId);
        $limite = $this->normalizarLetra($letraHasta);

        $grados = Grado::query()
            ->when($gradoId !== null, fn ($q) => $q->whereKey($gradoId), fn ($q) => $q->where('activo', true))
            ->orderBy('numero')
            ->get(['id']);

        $afectadas = 0;

        DB::transaction(function () use ($anio, $grados, $limite, &$afectadas) {
            foreach ($grados as $grado) {
                foreach (range('A', $limite) as $letra) {
                    $existente = Seccion::query()
                        ->where('anio_escolar_id', $anio->id)
                        ->where('grado_id', $grado->id)
                        ->where('letra', $letra)
                        ->first();

                    if ($existente === null) {
                        Seccion::create([
                            'anio_escolar_id' => $anio->id,
                            'grado_id' => $grado->id,
                            'letra' => $letra,
                            'activo' => true,
                        ]);
                        $afectadas++;
                    } elseif (! $existente->activo) {
                        $existente->update(['activo' => true]);
                        $afectadas++;
                    }
                }
            }
        });

        return $afectadas;
    }

    private function asegurarAnioEditable(int $anioEscolarId): AnioEscolar
    {
        $anio = AnioEscolar::query()->find($anioEscolarId);
        if ($anio === null) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        if ($anio->estado === 'cerrado') {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'No se pueden modificar secciones en un año escolar cerrado.',
            ]);
        }

        return $anio;
    }

    private function normalizarLetra(string $letra): string
    {
        $limpia = strtoupper(trim($letra));
        if (preg_match('/^[A-Z]$/', $limpia) !== 1) {
            throw ValidationException::withMessages([
                'letra' => 'La letra de sección debe ser un carácter entre A y Z.',
            ]);
        }

        return $limpia;
    }
}

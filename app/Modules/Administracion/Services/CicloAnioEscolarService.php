<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Events\AnioEscolarCerrado;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class CicloAnioEscolarService
{
    /**
     * @return list<array<string, mixed>>
     */
    public function listarConResumen(): array
    {
        return AnioEscolar::query()
            ->withCount([
                'secciones as secciones_activas_count' => fn ($q) => $q->where('activo', true),
                'secciones as secciones_totales_count',
                'asignacionesJefeTaller as jefes_vigentes_count' => fn ($q) => $q->whereNull('fecha_fin'),
            ])
            ->orderByDesc('anio')
            ->get()
            ->map(fn (AnioEscolar $a) => [
                'id' => (int) $a->id,
                'anio' => (int) $a->anio,
                'estado' => (string) $a->estado,
                'fecha_apertura' => $a->fecha_apertura?->toDateString(),
                'fecha_cierre' => $a->fecha_cierre?->toDateString(),
                'secciones_activas_count' => (int) $a->secciones_activas_count,
                'secciones_totales_count' => (int) $a->secciones_totales_count,
                'jefes_vigentes_count' => (int) $a->jefes_vigentes_count,
            ])
            ->values()
            ->all();
    }

    public function planificar(
        int $anio,
        ?string $fechaApertura = null,
        bool $generarSeccionesBase = true,
    ): AnioEscolar {
        if ($anio < 2000 || $anio > 2100) {
            throw ValidationException::withMessages([
                'anio' => 'El año escolar debe estar comprendido entre 2000 y 2100.',
            ]);
        }

        if (AnioEscolar::query()->where('anio', $anio)->exists()) {
            throw ValidationException::withMessages([
                'anio' => "El año escolar {$anio} ya se encuentra registrado.",
            ]);
        }

        return DB::transaction(function () use ($anio, $fechaApertura, $generarSeccionesBase) {
            $nuevo = AnioEscolar::create([
                'anio' => $anio,
                'estado' => 'planificado',
                'fecha_apertura' => $fechaApertura !== null && trim($fechaApertura) !== '' ? trim($fechaApertura) : null,
            ]);

            if ($generarSeccionesBase) {
                $grados = Grado::query()->where('activo', true)->orderBy('numero')->get(['id']);
                foreach ($grados as $grado) {
                    foreach (range('A', 'G') as $letra) {
                        Seccion::create([
                            'anio_escolar_id' => $nuevo->id,
                            'grado_id' => $grado->id,
                            'letra' => $letra,
                            'activo' => true,
                        ]);
                    }
                }
            }

            AuditoriaService::registrar(
                'planificar_anio_escolar',
                $nuevo,
                null,
                [
                    'anio' => $anio,
                    'estado' => 'planificado',
                    'secciones_base_generadas' => $generarSeccionesBase,
                ],
            );

            return $nuevo;
        });
    }

    public function activar(AnioEscolar $anioEscolar, ?string $fechaApertura = null): AnioEscolar
    {
        if ($anioEscolar->estado === 'cerrado') {
            throw ValidationException::withMessages([
                'anio_escolar' => 'Un año escolar cerrado es definitivo y no puede volver a activarse.',
            ]);
        }

        if ($anioEscolar->estado === 'activo') {
            throw ValidationException::withMessages([
                'anio_escolar' => 'Este año escolar ya se encuentra activo.',
            ]);
        }

        $otroActivo = AnioEscolar::query()
            ->where('estado', 'activo')
            ->whereKeyNot($anioEscolar->id)
            ->first();

        if ($otroActivo !== null) {
            throw ValidationException::withMessages([
                'anio_escolar' => "Ya existe un año escolar activo ({$otroActivo->anio}). Debe cerrarlo antes de activar el año {$anioEscolar->anio}.",
            ]);
        }

        return DB::transaction(function () use ($anioEscolar, $fechaApertura) {
            $antes = [
                'estado' => $anioEscolar->estado,
                'fecha_apertura' => $anioEscolar->fecha_apertura?->toDateString(),
            ];

            $aperturaFinal = ($fechaApertura !== null && trim($fechaApertura) !== '')
                ? trim($fechaApertura)
                : ($anioEscolar->fecha_apertura?->toDateString() ?? now()->toDateString());

            $anioEscolar->fill([
                'estado' => 'activo',
                'fecha_apertura' => $aperturaFinal,
            ]);
            $anioEscolar->save();

            AuditoriaService::registrar(
                'activar_anio_escolar',
                $anioEscolar,
                $antes,
                [
                    'estado' => 'activo',
                    'fecha_apertura' => $aperturaFinal,
                ],
            );

            return $anioEscolar->fresh();
        });
    }

    public function cerrar(
        AnioEscolar $anioEscolar,
        ?string $fechaCierre = null,
        ?string $motivo = null,
    ): AnioEscolar {
        if ($anioEscolar->estado === 'cerrado') {
            throw ValidationException::withMessages([
                'anio_escolar' => 'Este año escolar ya se encuentra cerrado.',
            ]);
        }

        if ($anioEscolar->estado === 'planificado') {
            $anioActivo = AnioEscolar::query()->where('estado', 'activo')->first();
            $esHistoricoAnterior = $anioActivo !== null
                ? (int) $anioEscolar->anio < (int) $anioActivo->anio
                : AnioEscolar::query()->where('anio', '>', $anioEscolar->anio)->exists();

            if (! $esHistoricoAnterior) {
                throw ValidationException::withMessages([
                    'anio_escolar' => 'Solo se puede cerrar el año escolar activo o un año anterior al activo registrado en estado planificado.',
                ]);
            }
        }

        $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;
        $cierreFinal = ($fechaCierre !== null && trim($fechaCierre) !== '')
            ? trim($fechaCierre)
            : now()->toDateString();

        $cerrado = DB::transaction(function () use ($anioEscolar, $cierreFinal, $motivoLimpio) {
            $antes = [
                'estado' => $anioEscolar->estado,
                'fecha_cierre' => $anioEscolar->fecha_cierre?->toDateString(),
            ];

            $anioEscolar->fill([
                'estado' => 'cerrado',
                'fecha_cierre' => $cierreFinal,
            ]);
            $anioEscolar->save();

            AuditoriaService::registrar(
                'cerrar_anio_escolar',
                $anioEscolar,
                $antes,
                [
                    'estado' => 'cerrado',
                    'fecha_cierre' => $cierreFinal,
                ],
                $motivoLimpio,
            );

            return $anioEscolar->fresh();
        });

        event(new AnioEscolarCerrado((int) $cerrado->id));

        return $cerrado;
    }
}

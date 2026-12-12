<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Contracts\PreparacionAnioEscolarService;
use App\Modules\Administracion\Database\Seeders\GradosSeeder;
use App\Modules\Administracion\Database\Seeders\RolesPermisosSeeder;
use App\Modules\Administracion\Database\Seeders\TalleresSeeder;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class PrepararAnioEscolarService implements PreparacionAnioEscolarService
{
    public function preparar(int $anio, array $letrasSeccion): array
    {
        if ($anio < 2000 || $anio > 2100) {
            throw ValidationException::withMessages(['anio' => "El año {$anio} no es válido."]);
        }

        $letras = array_values(array_unique(array_filter(
            array_map(fn ($l) => mb_strtoupper(trim((string) $l)), $letrasSeccion),
            fn (string $l) => preg_match('/^[A-Z]$/', $l) === 1,
        )));
        if ($letras === []) {
            throw ValidationException::withMessages(['secciones' => 'Indique al menos una letra de sección (A-Z).']);
        }

        $otroActivo = AnioEscolar::query()->where('estado', 'activo')->where('anio', '<>', $anio)->first();
        if ($otroActivo !== null) {
            throw ValidationException::withMessages([
                'anio' => "Ya existe otro año activo ({$otroActivo->anio}). La carga inicial es para una base nueva.",
            ]);
        }

        app(GradosSeeder::class)->run();
        app(TalleresSeeder::class)->run();
        app(RolesPermisosSeeder::class)->run();

        return DB::transaction(function () use ($anio, $letras) {
            $registro = AnioEscolar::firstOrCreate(
                ['anio' => $anio],
                ['estado' => 'activo', 'fecha_apertura' => "{$anio}-03-02"],
            );

            foreach (Grado::query()->orderBy('numero')->get() as $grado) {
                foreach ($letras as $letra) {
                    Seccion::firstOrCreate(
                        ['anio_escolar_id' => $registro->id, 'grado_id' => $grado->id, 'letra' => $letra],
                        ['activo' => true],
                    );
                }
            }

            return ['id' => (int) $registro->id, 'anio' => (int) $registro->anio, 'secciones_por_grado' => count($letras)];
        });
    }
}

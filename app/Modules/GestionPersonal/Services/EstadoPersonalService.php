<?php

namespace App\Modules\GestionPersonal\Services;

use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\DB;

final class EstadoPersonalService
{
    public function inactivar(Personal $personal, string $fechaCese, ?string $motivo = null): Personal
    {
        $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

        $actualizado = DB::transaction(function () use ($personal, $fechaCese, $motivoLimpio) {
            $antes = [
                'activo' => $personal->activo,
                'fecha_cese' => $personal->fecha_cese?->toDateString(),
                'motivo_inactivacion' => $personal->motivo_inactivacion,
            ];

            $personal->fill([
                'activo' => false,
                'fecha_cese' => $fechaCese,
                'motivo_inactivacion' => $motivoLimpio,
            ]);
            $personal->save();

            AuditoriaService::registrar(
                'inactivar_personal',
                $personal,
                $antes,
                [
                    'activo' => false,
                    'fecha_cese' => $fechaCese,
                    'motivo_inactivacion' => $motivoLimpio,
                ],
                $motivoLimpio,
            );

            return $personal;
        });

        return $actualizado;
    }

    public function reactivar(Personal $personal, ?string $motivo = null): Personal
    {
        $motivoLimpio = $motivo !== null && trim($motivo) !== '' ? trim($motivo) : null;

        return DB::transaction(function () use ($personal, $motivoLimpio) {
            $antes = [
                'activo' => $personal->activo,
                'fecha_cese' => $personal->fecha_cese?->toDateString(),
                'motivo_inactivacion' => $personal->motivo_inactivacion,
            ];

            $personal->fill([
                'activo' => true,
                'fecha_cese' => null,
                'motivo_inactivacion' => null,
            ]);
            $personal->save();

            AuditoriaService::registrar(
                'reactivar_personal',
                $personal,
                $antes,
                [
                    'activo' => true,
                    'fecha_cese' => null,
                    'motivo_inactivacion' => null,
                ],
                $motivoLimpio,
            );

            return $personal;
        });
    }
}

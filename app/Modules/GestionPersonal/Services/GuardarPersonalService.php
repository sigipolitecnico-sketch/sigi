<?php

namespace App\Modules\GestionPersonal\Services;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Support\Facades\DB;

final class GuardarPersonalService
{
    public function __construct(
        private readonly CargaHorariaPersonalService $cargaHoraria,
    ) {}

    /**
     * @param  array<string, mixed>  $datos
     */
    public function crear(array $datos): Personal
    {
        return DB::transaction(function () use ($datos) {
            $atributos = $this->normalizarAtributos($datos);
            $atributos['activo'] = true;
            $atributos['total_horas'] = 0;

            $personal = Personal::create($atributos);

            $areasCursos = is_array($datos['areas_cursos'] ?? null) ? $datos['areas_cursos'] : [];

            return $this->cargaHoraria->sincronizar($personal, $areasCursos);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     */
    public function actualizar(Personal $personal, array $datos): Personal
    {
        return DB::transaction(function () use ($personal, $datos) {
            $personal->fill($this->normalizarAtributos($datos));
            if ($personal->isDirty()) {
                $personal->save();
            }

            if (array_key_exists('areas_cursos', $datos) && is_array($datos['areas_cursos'])) {
                return $this->cargaHoraria->sincronizar($personal, $datos['areas_cursos']);
            }

            return $this->cargaHoraria->recalcularTotalHoras($personal);
        });
    }

    /**
     * @param  array<string, mixed>  $datos
     * @return array<string, mixed>
     */
    private function normalizarAtributos(array $datos): array
    {
        $textoONull = static function (mixed $valor): ?string {
            if ($valor === null) {
                return null;
            }
            $limpio = trim((string) $valor);

            return $limpio === '' ? null : $limpio;
        };

        return [
            'nombres' => trim((string) $datos['nombres']),
            'apellido_paterno' => trim((string) $datos['apellido_paterno']),
            'apellido_materno' => $textoONull($datos['apellido_materno'] ?? null),
            'dni' => $textoONull($datos['dni'] ?? null),
            'celular' => $textoONull($datos['celular'] ?? null),
            'especialidad' => $textoONull($datos['especialidad'] ?? null),
            'cargo' => $textoONull($datos['cargo'] ?? null),
            'aulas_a_cargo' => $textoONull($datos['aulas_a_cargo'] ?? null),
            'condicion_laboral' => $textoONull($datos['condicion_laboral'] ?? null),
            'fecha_ingreso' => $textoONull($datos['fecha_ingreso'] ?? null),
        ];
    }
}

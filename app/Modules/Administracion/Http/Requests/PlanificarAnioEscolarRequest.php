<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\AnioEscolar;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class PlanificarAnioEscolarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('gestionar', AnioEscolar::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'anio' => ['required', 'integer', 'between:2000,2100', Rule::unique('anios_escolares', 'anio')],
            'fecha_apertura' => ['nullable', 'date'],
            'generar_secciones_base' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'anio.unique' => 'Ese año escolar ya se encuentra registrado.',
            'anio.between' => 'El año escolar debe estar entre 2000 y 2100.',
        ];
    }
}

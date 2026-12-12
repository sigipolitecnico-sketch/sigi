<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class PrevisualizarImportacionTalleresRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('talleres.asignar_taller') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'seccion_defecto_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ConfirmarImportacionTalleresRequest extends FormRequest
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
            'lote_id' => ['required', 'string'],
            'omitir_errores' => ['nullable', 'boolean'],
        ];
    }
}

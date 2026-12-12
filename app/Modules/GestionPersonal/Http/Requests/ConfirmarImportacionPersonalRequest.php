<?php

namespace App\Modules\GestionPersonal\Http\Requests;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;

final class ConfirmarImportacionPersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('importar', Personal::class) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'lote_id' => ['required', 'string', 'max:100'],
            'omitir_errores' => ['nullable', 'boolean'],
        ];
    }
}

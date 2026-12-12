<?php

namespace App\Modules\GestionPersonal\Http\Requests;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;

final class PrevisualizarImportacionPersonalRequest extends FormRequest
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
            'archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'archivo.required' => 'Seleccione un archivo Excel (.xlsx, .xls o .csv).',
            'archivo.mimes' => 'El archivo debe estar en formato Excel (.xlsx, .xls) o CSV.',
            'archivo.max' => 'El archivo no debe superar los 5 MB.',
        ];
    }
}

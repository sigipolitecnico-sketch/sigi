<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Taller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardarTallerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('gestionarCatalogo', Taller::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('codigo')) {
            $this->merge(['codigo' => strtoupper(trim((string) $this->input('codigo')))]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Taller|null $taller */
        $taller = $this->route('taller');

        return [
            'codigo' => [
                'required',
                'string',
                'min:2',
                'max:20',
                'regex:/^[A-Z0-9_-]+$/',
                Rule::unique('talleres', 'codigo')->ignore($taller?->id),
            ],
            'nombre' => ['required', 'string', 'min:3', 'max:100'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'codigo.regex' => 'El código del taller solo admite letras mayúsculas, números y guiones.',
            'codigo.unique' => 'Ya existe un taller registrado con ese código.',
        ];
    }
}

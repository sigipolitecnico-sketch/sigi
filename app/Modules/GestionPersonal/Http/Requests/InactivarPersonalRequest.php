<?php

namespace App\Modules\GestionPersonal\Http\Requests;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;

final class InactivarPersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $personal = $this->route('personal');

        return $personal instanceof Personal
            && ($this->user()?->can('inactivar', $personal) ?? false);
    }

    protected function prepareForValidation(): void
    {
        if (! $this->has('motivo_inactivacion') && $this->has('motivo')) {
            $this->merge([
                'motivo_inactivacion' => $this->input('motivo'),
            ]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'fecha_cese' => ['required', 'date'],
            'motivo_inactivacion' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'fecha_cese.required' => 'Indique la fecha de cese o fin de vínculo.',
            'fecha_cese.date' => 'La fecha de cese no tiene un formato válido.',
        ];
    }
}

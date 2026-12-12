<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RetirarRolUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Usuario $objetivo */
        $objetivo = $this->route('usuario');

        return $this->user()?->can('asignarRoles', $objetivo) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rol' => ['required', 'string', Rule::in(array_keys(Permisos::ROLES))],
            'motivo_retiro' => ['required', 'string', 'min:3', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'motivo_retiro.required' => 'Indique el motivo del retiro del rol para conservar el historial de auditoría.',
            'motivo_retiro.min' => 'Describa brevemente el motivo del retiro del rol.',
        ];
    }
}

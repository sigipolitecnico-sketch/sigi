<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ActualizarCredencialesRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Usuario $objetivo */
        $objetivo = $this->route('usuario');

        return $this->user()?->can('gestionarCredenciales', $objetivo) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        /** @var Usuario $objetivo */
        $objetivo = $this->route('usuario');

        return [
            'usuario' => [
                'required',
                'string',
                'min:3',
                'max:60',
                'regex:/^[A-Za-z0-9._-]+$/',
                Rule::unique('usuarios', 'usuario')->ignore($objetivo->id),
            ],
            'password' => ['nullable', 'string', 'min:6', 'max:100'],
            'cerrar_sesiones' => ['sometimes', 'boolean'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'usuario.regex' => 'El usuario solo puede contener letras, números, puntos, guiones y guiones bajos.',
            'usuario.unique' => 'El nombre de usuario ingresado ya pertenece a otra cuenta.',
            'password.min' => 'La nueva contraseña debe tener al menos 6 caracteres.',
        ];
    }
}

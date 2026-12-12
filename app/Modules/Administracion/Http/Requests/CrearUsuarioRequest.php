<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CrearUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Usuario::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre_encargado' => ['required', 'string', 'min:3', 'max:150'],
            'usuario' => ['required', 'string', 'min:3', 'max:60', 'regex:/^[A-Za-z0-9._-]+$/', Rule::unique('usuarios', 'usuario')],
            'password' => ['required', 'string', 'min:6', 'max:100'],
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['required', 'string', Rule::in(array_keys(Permisos::ROLES))],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'nombre_encargado.required' => 'Escriba el nombre de la persona encargada de la cuenta.',
            'usuario.regex' => 'El usuario solo puede contener letras, números, puntos, guiones y guiones bajos.',
            'usuario.unique' => 'El nombre de usuario ingresado ya está registrado.',
            'password.min' => 'La contraseña debe tener al menos 6 caracteres.',
            'roles.required' => 'Seleccione al menos un rol inicial para la cuenta.',
            'roles.min' => 'Seleccione al menos un rol inicial para la cuenta.',
        ];
    }
}

<?php

namespace App\Modules\Administracion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ActualizarGradoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administracion.estructura.gestionar') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'nombre' => ['required', 'string', 'min:2', 'max:10'],
            'activo' => ['required', 'boolean'],
        ];
    }
}

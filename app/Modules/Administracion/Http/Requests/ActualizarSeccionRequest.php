<?php

namespace App\Modules\Administracion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ActualizarSeccionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administracion.estructura.gestionar') ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'letra' => ['required', 'string', 'size:1', 'regex:/^[A-Za-z]$/'],
            'activo' => ['required', 'boolean'],
        ];
    }
}

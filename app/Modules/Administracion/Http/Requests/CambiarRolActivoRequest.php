<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Support\Permisos;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class CambiarRolActivoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'rol' => ['required', 'string', Rule::in(array_keys(Permisos::ROLES))],
        ];
    }
}

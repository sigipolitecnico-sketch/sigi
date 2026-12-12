<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Usuario;
use Illuminate\Foundation\Http\FormRequest;

final class DesbloquearUsuarioRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Usuario $objetivo */
        $objetivo = $this->route('usuario');

        return $this->user()?->can('cambiarEstado', $objetivo) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'observacion' => ['nullable', 'string', 'max:500'],
        ];
    }
}

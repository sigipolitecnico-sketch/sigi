<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Taller;
use Illuminate\Foundation\Http\FormRequest;

final class CambiarEstadoTallerRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Taller $taller */
        $taller = $this->route('taller');

        return $this->user()?->can('gestionarCatalogo', $taller) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'activo' => ['required', 'boolean'],
        ];
    }
}

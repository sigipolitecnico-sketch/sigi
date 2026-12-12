<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Taller;
use Illuminate\Foundation\Http\FormRequest;

final class FinalizarAsignacionJefeRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('asignarJefes', Taller::class) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'fecha_fin' => ['required', 'date'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }
}

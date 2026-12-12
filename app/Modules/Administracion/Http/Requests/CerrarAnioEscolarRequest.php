<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\AnioEscolar;
use Illuminate\Foundation\Http\FormRequest;

final class CerrarAnioEscolarRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var AnioEscolar $anio */
        $anio = $this->route('anioEscolar');

        return $this->user()?->can('gestionar', $anio) ?? false;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'fecha_cierre' => ['nullable', 'date'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }
}

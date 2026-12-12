<?php

namespace App\Modules\Administracion\Http\Requests;

use App\Modules\Administracion\Models\Taller;
use Illuminate\Foundation\Http\FormRequest;

final class AsignarJefeTallerRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('asignarJefes', Taller::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $anioRuta = $this->route('anioEscolar');
        if (! $this->has('anio_escolar_id') && is_object($anioRuta) && isset($anioRuta->id)) {
            $this->merge(['anio_escolar_id' => (int) $anioRuta->id]);
        }
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'anio_escolar_id' => ['required', 'integer', 'exists:anios_escolares,id'],
            'taller_id' => ['required', 'integer', 'exists:talleres,id'],
            'usuario_id' => ['required', 'integer', 'exists:usuarios,id'],
            'fecha_inicio' => ['required', 'date'],
            'motivo' => ['nullable', 'string', 'max:500'],
        ];
    }
}

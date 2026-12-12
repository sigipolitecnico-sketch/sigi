<?php

namespace App\Modules\Administracion\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class GenerarLoteSeccionesRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('administracion.estructura.gestionar') ?? false;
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
            'letra_hasta' => ['required', 'string', 'size:1', 'regex:/^[A-Za-z]$/'],
            'grado_id' => ['nullable', 'integer', 'exists:grados,id'],
        ];
    }
}

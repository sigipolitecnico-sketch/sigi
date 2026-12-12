<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class RegistrarDevolucionPagoRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('talleres.pagos.devolver') === true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'monto' => ['required', 'numeric', 'min:0.01'],
            'fecha' => ['required', 'date'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
            'sigue_debiendo' => ['required', 'boolean'],
            'constancia' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'monto.required' => 'Indique el monto devuelto.',
            'fecha.required' => 'Indique la fecha de la devolución.',
            'motivo.required' => 'El motivo de la devolución es obligatorio.',
            'sigue_debiendo.required' => 'Indique si el alumno sigue debiendo la cuota.',
        ];
    }
}

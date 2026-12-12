<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class EditarPagoAnioAnteriorRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();
        if ($usuario === null) {
            return false;
        }

        // Solo la Subdirectora (única con vista de todos los talleres) edita pagos de años anteriores
        return $usuario->can('talleres.pagos.registrar') && $usuario->can('talleres.ver_todos');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'anio_correspondiente' => ['required', 'integer', 'min:1990', 'max:2100'],
            'grado_correspondiente_id' => ['required', 'integer', 'min:1'],
            'taller_correspondiente_id' => ['nullable', 'integer', 'min:1'],
            'concepto_nombre' => ['nullable', 'string', 'max:120'],
            'monto_cuota' => ['nullable', 'numeric', 'gt:0', 'max:99999999.99'],
            'monto_pagado' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'voucher_fecha' => ['nullable', 'date'],
            'voucher_numero' => ['nullable', 'string', 'max:40'],
            'nota' => ['nullable', 'string', 'max:1000'],
            'cuenta_en_estadisticas' => ['required', 'boolean'],
            'evidencia' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'anio_correspondiente.required' => 'Indique el año anterior al que corresponde el pago.',
            'grado_correspondiente_id.required' => 'Seleccione el grado que cursaba el estudiante en ese año.',
            'monto_pagado.required' => 'El monto pagado es obligatorio.',
            'monto_pagado.gt' => 'El monto pagado debe ser mayor a S/ 0.00.',
            'voucher_fecha.required' => 'La fecha de pago es obligatoria.',
            'cuenta_en_estadisticas.required' => 'Indique si este pago cuenta o no en las estadísticas del año.',
        ];
    }
}

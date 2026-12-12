<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\PagoEstudiante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RegistrarPagoEstudianteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pago = $this->route('pago');

        return $pago instanceof PagoEstudiante
            && Gate::allows('registrar', $pago);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'voucher_numero' => ['nullable', 'string', 'max:40'],
            'voucher_fecha' => ['nullable', 'date'],
            'monto_pagado' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'abono_adicional' => ['nullable', 'numeric', 'min:0', 'max:99999999.99'],
            'nota' => ['nullable', 'string', 'max:1000'],
            'evidencia' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'monto_pagado.required' => 'Indique el monto abonado.',
            'evidencia.mimes' => 'La evidencia debe ser un archivo PDF o imagen (JPG, PNG, WEBP).',
        ];
    }
}

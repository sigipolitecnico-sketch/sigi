<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\PagoEstudiante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RevertirPagoEstudianteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $pago = $this->route('pago');

        return $pago instanceof PagoEstudiante
            && Gate::allows('corregir', $pago);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'El motivo para revertir el pago a deuda es obligatorio.',
        ];
    }
}

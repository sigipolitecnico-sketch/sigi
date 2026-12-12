<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\ConceptoPago;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class GuardarConceptoPagoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $concepto = $this->route('concepto');
        if ($concepto instanceof ConceptoPago) {
            return Gate::allows('update', $concepto);
        }

        $anioId = (int) ($this->input('anio_escolar_id') ?: $this->session()->get('anio_escolar_id', 0));

        return Gate::allows('manage', [ConceptoPago::class, $anioId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $esActualizacion = $this->route('concepto') instanceof ConceptoPago;

        return [
            'anio_escolar_id' => [$esActualizacion ? 'sometimes' : 'required', 'integer', 'min:1'],
            'taller_id' => [$esActualizacion ? 'sometimes' : 'required', 'integer', 'min:1'],
            'nombre' => ['nullable', 'string', 'max:100'],
            'monto' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'orden' => ['nullable', 'integer', 'min:1', 'max:999'],
            'activo' => ['sometimes', 'boolean'],
            'grado_ids' => ['nullable', 'array'],
            'grado_ids.*' => ['integer', 'min:1'],
        ];
    }
}

<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\InscripcionTaller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class AsignarTallerInicialRequest extends FormRequest
{
    public function authorize(): bool
    {
        $anioId = (int) ($this->input('anio_escolar_id') ?: $this->session()->get('anio_escolar_id', 0));

        return Gate::allows('asignar', [InscripcionTaller::class, $anioId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'anio_escolar_id' => ['required', 'integer', 'min:1'],
            'estudiante_id' => ['required', 'integer', 'min:1'],
            'taller_id' => ['required', 'integer', 'min:1'],
            'fecha_asignacion' => ['nullable', 'date'],
        ];
    }
}

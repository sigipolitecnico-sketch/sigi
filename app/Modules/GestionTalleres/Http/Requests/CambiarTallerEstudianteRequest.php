<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\InscripcionTaller;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class CambiarTallerEstudianteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $inscripcion = $this->route('inscripcion');

        return $inscripcion instanceof InscripcionTaller
            && Gate::allows('cambiar', $inscripcion);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'taller_destino_id' => ['required', 'integer', 'min:1'],
            'seccion_destino_id' => ['nullable', 'integer', 'min:1'],
            'fecha_cambio' => ['nullable', 'date'],
            'motivo' => ['required', 'string', 'min:3', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'motivo.required' => 'El motivo del cambio de taller es obligatorio.',
            'motivo.min' => 'Describa brevemente el motivo del cambio de taller.',
        ];
    }
}

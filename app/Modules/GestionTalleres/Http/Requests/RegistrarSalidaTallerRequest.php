<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RegistrarSalidaTallerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $usuario = $this->user();

        return $usuario !== null
            && ($usuario->can('talleres.asignar_taller') || $usuario->can('talleres.cambiar_taller'));
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'matricula_id' => ['required', 'integer', 'min:1'],
            'situacion' => ['required', 'string', Rule::in(['trasladado', 'retirado'])],
            'fecha_salida' => ['required', 'date'],
            'taller_id' => ['nullable', 'integer', 'min:1'],
            'motivo' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

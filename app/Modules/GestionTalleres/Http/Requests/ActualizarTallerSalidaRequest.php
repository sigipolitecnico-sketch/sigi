<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class ActualizarTallerSalidaRequest extends FormRequest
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
            'taller_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

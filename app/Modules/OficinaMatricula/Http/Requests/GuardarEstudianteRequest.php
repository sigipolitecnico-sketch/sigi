<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\Estudiante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class GuardarEstudianteRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Estudiante|null $estudiante */
        $estudiante = $this->route('estudiante');

        return $estudiante !== null
            ? Gate::allows('update', $estudiante)
            : Gate::allows('create', Estudiante::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'apellido_paterno' => ['required', 'string', 'max:60'],
            'apellido_materno' => ['nullable', 'string', 'max:60'],
            'nombres' => ['required', 'string', 'max:100'],
            'tipo_documento' => ['nullable', 'string', 'max:12'],
            'numero_documento' => ['nullable', 'string', 'max:15'],
            'codigo_siagie' => ['nullable', 'string', 'max:20'],
            'direccion' => ['nullable', 'string', 'max:255'],

            'apoderado_id' => ['nullable', 'integer', 'min:1'],
            'quitar_apoderado' => ['nullable', 'boolean'],
            'apoderado_apellidos' => ['nullable', 'string', 'max:120'],
            'apoderado_nombres' => ['nullable', 'string', 'max:120'],
            'apoderado_tipo_documento' => ['nullable', 'string', 'max:12'],
            'apoderado_numero_documento' => ['nullable', 'string', 'max:15'],
            'apoderado_telefono' => ['nullable', 'string', 'max:20'],
        ];
    }
}

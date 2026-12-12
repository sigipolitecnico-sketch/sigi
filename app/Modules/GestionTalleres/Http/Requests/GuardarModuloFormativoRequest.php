<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\ModuloFormativo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class GuardarModuloFormativoRequest extends FormRequest
{
    public function authorize(): bool
    {
        $modulo = $this->route('modulo');
        if ($modulo instanceof ModuloFormativo) {
            return Gate::allows('update', $modulo);
        }

        $anioId = (int) ($this->input('anio_escolar_id') ?: $this->session()->get('anio_escolar_id', 0));

        return Gate::allows('manage', [ModuloFormativo::class, $anioId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $esActualizacion = $this->route('modulo') instanceof ModuloFormativo;

        return [
            'anio_escolar_id' => [$esActualizacion ? 'sometimes' : 'required', 'integer', 'min:1'],
            'taller_id' => [$esActualizacion ? 'sometimes' : 'required', 'integer', 'min:1'],
            'grado_id' => ['required', 'integer', 'min:1'],
            'nombre' => ['required', 'string', 'max:500'],
            'descripcion' => ['nullable', 'string', 'max:2000'],
            'activo' => ['sometimes', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'grado_id.required' => 'Debe seleccionar el grado de secundaria.',
            'nombre.required' => 'La denominación del módulo formativo es obligatoria.',
            'nombre.max' => 'La denominación del módulo formativo no debe superar los 500 caracteres.',
            'descripcion.max' => 'La descripción no debe superar los 2000 caracteres.',
        ];
    }
}

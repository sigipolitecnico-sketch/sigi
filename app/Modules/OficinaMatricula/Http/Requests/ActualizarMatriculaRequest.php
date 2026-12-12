<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ActualizarMatriculaRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Matricula $matricula */
        $matricula = $this->route('matricula');

        return Gate::allows('update', $matricula);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'seccion_id' => ['required', 'integer', 'min:1'],
            'tipo' => ['required', 'string', 'in:nuevo,ratificacion,traslado'],
            'fecha_matricula' => ['required', 'date'],
            'observacion' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class CambiarEstadoMatriculaRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var Matricula $matricula */
        $matricula = $this->route('matricula');

        return Gate::allows('trasladarRetirar', $matricula);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'estado' => ['required', 'string', 'in:trasladado,retirado'],
            'fecha_salida' => ['required', 'date'],
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}

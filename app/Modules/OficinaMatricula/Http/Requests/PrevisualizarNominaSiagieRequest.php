<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class PrevisualizarNominaSiagieRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('importar', Matricula::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'archivo' => ['required', 'file', 'mimes:xlsx,xls,csv,txt', 'max:10240'],
            'anio_escolar_id' => ['nullable', 'integer', 'min:1'],
            'seccion_defecto_id' => ['nullable', 'integer', 'min:1'],
        ];
    }
}

<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\Matricula;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class ConfirmarNominaSiagieRequest extends FormRequest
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
            'lote_id' => ['required', 'string', 'max:100'],
            'omitir_errores' => ['nullable', 'boolean'],
        ];
    }
}

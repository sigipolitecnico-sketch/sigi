<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class AnularDerivacionDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DerivacionDocumento $derivacion */
        $derivacion = $this->route('derivacion');

        return Gate::allows('anular', $derivacion);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['required', 'string', 'min:3', 'max:1000'],
        ];
    }
}

<?php

namespace App\Modules\OficinaMatricula\Http\Requests;

use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class GuardarDerivacionDocumentoRequest extends FormRequest
{
    public function authorize(): bool
    {
        /** @var DerivacionDocumento|null $derivacion */
        $derivacion = $this->route('derivacion');

        return $derivacion !== null
            ? Gate::allows('update', $derivacion)
            : Gate::allows('create', DerivacionDocumento::class);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $esEdicion = $this->route('derivacion') !== null;

        return [
            'anio_escolar_id' => $esEdicion ? ['nullable', 'integer', 'min:1'] : ['required', 'integer', 'min:1'],
            'fecha_ingreso' => ['required', 'date'],
            'documento' => ['required', 'string', 'max:200'],
            'interesado_modo' => ['nullable', 'string', 'in:personal,apoderado,texto'],
            'interesado_personal_id' => ['nullable', 'integer', 'min:1'],
            'interesado_apoderado_id' => ['nullable', 'integer', 'min:1'],
            'interesado_texto' => ['nullable', 'string', 'max:200'],
            'tipo_documento' => ['required', 'string', 'max:80'],
            'asunto' => ['required', 'string', 'max:2000'],
            'destino' => ['nullable', 'string', 'max:150'],
            'fecha_derivacion' => ['nullable', 'date'],
            'observacion' => ['nullable', 'string', 'max:1500'],
        ];
    }
}

<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RegistrarRecordatorioWhatsappRequest extends FormRequest
{
    public function authorize(): bool
    {
        $anioId = (int) ($this->input('anio_escolar_id') ?: $this->session()->get('anio_escolar_id', 0));

        return Gate::allows('registrar', [ComunicacionApoderado::class, $anioId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'anio_escolar_id' => ['required', 'integer', 'min:1'],
            'estudiante_id' => ['required', 'integer', 'min:1'],
            'telefono_destino' => ['required', 'string', 'max:20'],
            'asunto' => ['required', 'string', 'max:200'],
            'mensaje' => ['required', 'string', 'max:6000'],
            'adjuntar_historial' => ['sometimes', 'boolean'],
        ];
    }
}

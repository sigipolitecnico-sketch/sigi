<?php

namespace App\Modules\GestionPersonal\Http\Requests;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;

final class SincronizarAreasCursosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $personal = $this->route('personal');

        return $personal instanceof Personal
            && ($this->user()?->can('update', $personal) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'areas_cursos' => ['present', 'array', 'max:40'],
            'areas_cursos.*.id' => ['nullable', 'integer'],
            'areas_cursos.*.nombre' => ['required', 'string', 'max:120'],
            'areas_cursos.*.horas' => ['required', 'integer', 'min:0', 'max:60'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'areas_cursos.*.nombre.required' => 'Indique el nombre del área o curso.',
            'areas_cursos.*.horas.required' => 'Indique las horas del área o curso.',
            'areas_cursos.*.horas.min' => 'Las horas no pueden ser negativas.',
        ];
    }
}

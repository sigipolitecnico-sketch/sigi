<?php

namespace App\Modules\GestionPersonal\Http\Requests;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class GuardarPersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $personal = $this->route('personal');

        if ($personal instanceof Personal) {
            return $this->user()?->can('update', $personal) ?? false;
        }

        return $this->user()?->can('create', Personal::class) ?? false;
    }

    protected function prepareForValidation(): void
    {
        $nuloSiVacio = static function (mixed $valor): ?string {
            if ($valor === null) {
                return null;
            }
            $limpio = trim((string) $valor);

            return $limpio === '' ? null : $limpio;
        };

        $this->merge([
            'nombres' => trim((string) $this->input('nombres', '')),
            'apellido_paterno' => trim((string) $this->input('apellido_paterno', '')),
            'apellido_materno' => $nuloSiVacio($this->input('apellido_materno')),
            'dni' => $nuloSiVacio($this->input('dni')),
            'celular' => $nuloSiVacio($this->input('celular')),
            'especialidad' => $nuloSiVacio($this->input('especialidad')),
            'cargo' => $nuloSiVacio($this->input('cargo')),
            'aulas_a_cargo' => $nuloSiVacio($this->input('aulas_a_cargo')),
            'condicion_laboral' => $nuloSiVacio($this->input('condicion_laboral')),
            'fecha_ingreso' => $nuloSiVacio($this->input('fecha_ingreso')),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $personal = $this->route('personal');
        $personalId = $personal instanceof Personal ? $personal->id : null;

        return [
            'nombres' => ['required', 'string', 'max:100'],
            'apellido_paterno' => ['required', 'string', 'max:60'],
            'apellido_materno' => ['nullable', 'string', 'max:60'],
            'dni' => [
                'nullable',
                'string',
                'regex:/^[0-9]{8}$/',
                Rule::unique('personal', 'dni')->ignore($personalId),
            ],
            'celular' => ['nullable', 'string', 'max:20'],
            'especialidad' => ['nullable', 'string', 'max:120'],
            'cargo' => ['nullable', 'string', 'max:120'],
            'aulas_a_cargo' => ['nullable', 'string', 'max:1000'],
            'condicion_laboral' => ['nullable', 'string', Rule::in(['nombrado', 'contratado'])],
            'fecha_ingreso' => ['nullable', 'date'],
            'areas_cursos' => ['nullable', 'array', 'max:40'],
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
            'nombres.required' => 'Ingrese los nombres del trabajador.',
            'apellido_paterno.required' => 'Ingrese el apellido paterno.',
            'dni.regex' => 'El DNI debe contener exactamente 8 dígitos numéricos.',
            'dni.unique' => 'Ya existe una ficha de personal registrada con este número de DNI.',
            'condicion_laboral.in' => 'La condición laboral debe ser nombrado o contratado.',
            'areas_cursos.*.nombre.required' => 'Indique el nombre del área o curso asignado.',
            'areas_cursos.*.horas.required' => 'Indique las horas asignadas al área o curso.',
            'areas_cursos.*.horas.min' => 'Las horas asignadas no pueden ser negativas.',
        ];
    }
}

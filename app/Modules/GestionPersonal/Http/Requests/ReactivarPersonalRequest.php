<?php

namespace App\Modules\GestionPersonal\Http\Requests;

use App\Modules\GestionPersonal\Models\Personal;
use Illuminate\Foundation\Http\FormRequest;

final class ReactivarPersonalRequest extends FormRequest
{
    public function authorize(): bool
    {
        $personal = $this->route('personal');

        return $personal instanceof Personal
            && ($this->user()?->can('reactivar', $personal) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'motivo' => ['nullable', 'string', 'max:1000'],
        ];
    }
}

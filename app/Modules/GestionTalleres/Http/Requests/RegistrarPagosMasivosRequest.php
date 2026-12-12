<?php

namespace App\Modules\GestionTalleres\Http\Requests;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

final class RegistrarPagosMasivosRequest extends FormRequest
{
    public function authorize(): bool
    {
        $tallerId = (int) $this->route('taller');
        $anioId = $this->resolverAnioContextoId();

        return $tallerId > 0
            && $anioId > 0
            && Gate::allows('registrarEnTaller', [PagoEstudiante::class, $tallerId, $anioId]);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'anio_escolar_id' => ['nullable', 'integer', 'min:1'],
            'items' => ['required', 'array', 'min:1', 'max:500'],
            'items.*.pago_id' => ['required', 'integer', 'distinct', 'min:1'],
            'items.*.monto_pagado' => ['required', 'numeric', 'min:0', 'max:99999999.99'],
            'items.*.voucher_numero' => ['nullable', 'string', 'max:40'],
            'items.*.voucher_fecha' => ['nullable', 'date'],
            'items.*.nota' => ['nullable', 'string', 'max:1000'],
            'items.*.evidencia' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:15360'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Seleccione al menos un registro de pago para procesar en lote.',
            'items.*.monto_pagado.required' => 'El monto pagado es obligatorio en cada fila seleccionada.',
            'items.*.evidencia.mimes' => 'Cada evidencia debe ser un archivo PDF o imagen (JPG, PNG, WEBP).',
        ];
    }

    public function resolverAnioContextoId(): int
    {
        /** @var AnioEscolarService $anioService */
        $anioService = app(AnioEscolarService::class);

        if ($this->filled('anio_escolar_id') && is_numeric($this->input('anio_escolar_id'))) {
            $idInput = (int) $this->input('anio_escolar_id');
            if ($idInput > 0 && $anioService->obtener($idInput) !== null) {
                return $idInput;
            }
        }

        $idSesion = (int) $this->session()->get('anio_escolar_id', 0);
        if ($idSesion > 0 && $anioService->obtener($idSesion) !== null) {
            return $idSesion;
        }

        return (int) ($anioService->anioActivo()['id'] ?? 0);
    }
}

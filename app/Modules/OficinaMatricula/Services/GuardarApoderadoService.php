<?php

namespace App\Modules\OficinaMatricula\Services;

use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Support\ValidadorIdentificacion;
use Illuminate\Validation\ValidationException;

final class GuardarApoderadoService
{
    /**
     * Crea o actualiza un Apoderado.
     *
     * @param  array<string, mixed>  $datos
     */
    public function guardar(array $datos, ?Apoderado $actual = null): Apoderado
    {
        $apellidos = ValidadorIdentificacion::limpiarTexto($datos['apellidos'] ?? null);
        $nombres = ValidadorIdentificacion::limpiarTexto($datos['nombres'] ?? null);
        $telefono = ValidadorIdentificacion::limpiarTexto($datos['telefono'] ?? null);

        if ($apellidos === null) {
            throw ValidationException::withMessages([
                'apoderado_apellidos' => 'Los apellidos del apoderado son obligatorios.',
            ]);
        }

        if ($nombres === null) {
            throw ValidationException::withMessages([
                'apoderado_nombres' => 'Los nombres del apoderado son obligatorios.',
            ]);
        }

        $doc = ValidadorIdentificacion::normalizarDocumento(
            $datos['tipo_documento'] ?? null,
            $datos['numero_documento'] ?? null,
            'apoderado_tipo_documento',
            'apoderado_numero_documento',
        );

        if ($doc['errores'] !== []) {
            throw ValidationException::withMessages($doc['errores']);
        }

        // Si es creacion y el documento ya pertenece a un apoderado registrado, reutiliza y actualiza esa ficha unica.
        if ($actual === null && $doc['numero_documento'] !== null) {
            $existentePorDoc = Apoderado::query()
                ->where('numero_documento', $doc['numero_documento'])
                ->first();

            if ($existentePorDoc !== null) {
                $actual = $existentePorDoc;
            }
        }

        if ($doc['numero_documento'] !== null) {
            $duplicado = Apoderado::query()
                ->where('numero_documento', $doc['numero_documento'])
                ->when($actual !== null, fn ($q) => $q->whereKeyNot($actual->id))
                ->exists();

            if ($duplicado) {
                throw ValidationException::withMessages([
                    'apoderado_numero_documento' => 'El número de documento del apoderado ya está registrado en otra ficha.',
                ]);
            }
        }

        $atributos = [
            'apellidos' => $apellidos,
            'nombres' => $nombres,
            'tipo_documento' => $doc['tipo_documento'],
            'numero_documento' => $doc['numero_documento'],
            'telefono' => $telefono,
            'activo' => array_key_exists('activo', $datos) ? (bool) $datos['activo'] : true,
        ];

        if ($actual !== null) {
            $actual->fill($atributos);
            $actual->save();

            return $actual;
        }

        return Apoderado::create($atributos);
    }

    /**
     * Resuelve el apoderado desde un payload combinado de estudiante/matricula/ratificacion.
     *
     * @param  array<string, mixed>  $datos
     */
    public function resolverDesdeFormulario(array $datos, ?Apoderado $apoderadoPrevio = null): ?Apoderado
    {
        $apoderadoId = isset($datos['apoderado_id']) && is_numeric($datos['apoderado_id'])
            ? (int) $datos['apoderado_id']
            : 0;

        $apellidos = ValidadorIdentificacion::limpiarTexto($datos['apoderado_apellidos'] ?? null);
        $nombres = ValidadorIdentificacion::limpiarTexto($datos['apoderado_nombres'] ?? null);
        $tipoDoc = ValidadorIdentificacion::limpiarTexto($datos['apoderado_tipo_documento'] ?? null);
        $numDoc = ValidadorIdentificacion::limpiarCodigo($datos['apoderado_numero_documento'] ?? null);
        $telefono = ValidadorIdentificacion::limpiarTexto($datos['apoderado_telefono'] ?? null);

        $enviaDatosApoderado = $apellidos !== null
            || $nombres !== null
            || $tipoDoc !== null
            || $numDoc !== null
            || $telefono !== null;

        if ($apoderadoId > 0) {
            $existente = Apoderado::query()->find($apoderadoId);
            if ($existente === null) {
                throw ValidationException::withMessages([
                    'apoderado_id' => 'El apoderado seleccionado no existe.',
                ]);
            }

            if ($enviaDatosApoderado) {
                return $this->guardar([
                    'apellidos' => $apellidos ?? $existente->apellidos,
                    'nombres' => $nombres ?? $existente->nombres,
                    'tipo_documento' => array_key_exists('apoderado_tipo_documento', $datos) ? $tipoDoc : $existente->tipo_documento,
                    'numero_documento' => array_key_exists('apoderado_numero_documento', $datos) ? $numDoc : $existente->numero_documento,
                    'telefono' => array_key_exists('apoderado_telefono', $datos) ? $telefono : $existente->telefono,
                    'activo' => true,
                ], $existente);
            }

            return $existente;
        }

        if (! $enviaDatosApoderado) {
            if (! empty($datos['quitar_apoderado'])) {
                return null;
            }

            return $apoderadoPrevio;
        }

        // Si el estudiante ya tenia un apoderado vinculado y no se envio otro ID ni otro documento existente, actualiza o crea segun corresponda
        $objetivo = null;
        if ($apoderadoPrevio !== null && $numDoc === null && $apellidos !== null && $nombres !== null) {
            // Si coinciden nombres o es edicion directa del apoderado vinculado sin cambiar a otra persona con documento
            if (
                mb_strtolower($apoderadoPrevio->apellidos) === mb_strtolower($apellidos)
                && mb_strtolower($apoderadoPrevio->nombres) === mb_strtolower($nombres)
            ) {
                $objetivo = $apoderadoPrevio;
            }
        } elseif ($apoderadoPrevio !== null && $numDoc !== null && $apoderadoPrevio->numero_documento === $numDoc) {
            $objetivo = $apoderadoPrevio;
        }

        return $this->guardar([
            'apellidos' => $apellidos,
            'nombres' => $nombres,
            'tipo_documento' => $tipoDoc,
            'numero_documento' => $numDoc,
            'telefono' => $telefono,
            'activo' => true,
        ], $objetivo);
    }

    /**
     * @return list<array{id:int, nombre_completo:string, apellidos:string, nombres:string, tipo_documento:?string, numero_documento:?string, telefono:?string}>
     */
    public function buscar(string $texto, int $limite = 20): array
    {
        $limpio = trim($texto);
        if ($limpio === '') {
            return [];
        }

        $patron = '%'.str_replace(['%', '_'], ['\\%', '\\_'], $limpio).'%';

        return Apoderado::query()
            ->where('activo', true)
            ->where(function ($q) use ($patron, $limpio) {
                $q->where('numero_documento', 'ilike', $limpio.'%')
                    ->orWhere('apellidos', 'ilike', $patron)
                    ->orWhere('nombres', 'ilike', $patron);
            })
            ->orderBy('apellidos')
            ->orderBy('nombres')
            ->limit($limite)
            ->get()
            ->map(fn (Apoderado $a) => [
                'id' => (int) $a->id,
                'nombre_completo' => $a->nombreCompleto(),
                'apellidos' => (string) $a->apellidos,
                'nombres' => (string) $a->nombres,
                'tipo_documento' => $a->tipo_documento,
                'numero_documento' => $a->numero_documento,
                'telefono' => $a->telefono,
            ])
            ->values()
            ->all();
    }
}

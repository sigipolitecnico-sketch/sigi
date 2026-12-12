<?php

namespace App\Modules\OficinaMatricula\Support;

final class ValidadorIdentificacion
{
    public const TIPOS_DOCUMENTO = ['dni', 'ce', 'pasaporte', 'otro'];

    /**
     * Normaliza y valida el par (tipo_documento, numero_documento).
     *
     * @return array{tipo_documento: ?string, numero_documento: ?string, errores: array<string, string>}
     */
    public static function normalizarDocumento(
        mixed $tipoRaw,
        mixed $numeroRaw,
        string $campoTipo = 'tipo_documento',
        string $campoNumero = 'numero_documento',
    ): array {
        $tipo = self::limpiarTexto($tipoRaw);
        $numero = self::limpiarCodigo($numeroRaw);
        $errores = [];

        if ($tipo !== null) {
            $tipo = mb_strtolower($tipo);
            $mapaAlias = [
                'dni' => 'dni',
                'd.n.i.' => 'dni',
                'documento nacional de identidad' => 'dni',
                'ce' => 'ce',
                'c.e.' => 'ce',
                'carnet de extranjeria' => 'ce',
                'carné de extranjería' => 'ce',
                'carne de extranjeria' => 'ce',
                'pasaporte' => 'pasaporte',
                'pas' => 'pasaporte',
                'otro' => 'otro',
                'otros' => 'otro',
                'ptp' => 'otro',
                'cpp' => 'otro',
            ];
            $tipo = $mapaAlias[$tipo] ?? $tipo;
        }

        if ($tipo === null && $numero === null) {
            return [
                'tipo_documento' => null,
                'numero_documento' => null,
                'errores' => [],
            ];
        }

        if ($tipo === null && $numero !== null) {
            $errores[$campoTipo] = 'Seleccione el tipo de documento cuando ingrese un número de documento.';

            return [
                'tipo_documento' => null,
                'numero_documento' => $numero,
                'errores' => $errores,
            ];
        }

        if ($tipo !== null && $numero === null) {
            $errores[$campoNumero] = 'Ingrese el número de documento o deje vacío también el tipo de documento.';

            return [
                'tipo_documento' => $tipo,
                'numero_documento' => null,
                'errores' => $errores,
            ];
        }

        if (! in_array($tipo, self::TIPOS_DOCUMENTO, true)) {
            $errores[$campoTipo] = 'El tipo de documento debe ser dni, ce, pasaporte u otro.';
        } elseif ($tipo === 'dni') {
            if (! preg_match('/^[0-9]{8}$/', (string) $numero)) {
                $errores[$campoNumero] = 'El DNI debe contener exactamente 8 dígitos numéricos.';
            }
        } else {
            $numero = mb_strtoupper((string) $numero);
            if (! preg_match('/^[A-Z0-9]{4,15}$/', $numero)) {
                $errores[$campoNumero] = 'El documento extranjero u otro debe ser alfanumérico de 4 a 15 caracteres.';
            }
        }

        return [
            'tipo_documento' => $tipo,
            'numero_documento' => $numero,
            'errores' => $errores,
        ];
    }

    /**
     * Normaliza y valida el codigo SIAGIE de 14 digitos. Jamas lo autogenera.
     *
     * @return array{codigo_siagie: ?string, error: ?string}
     */
    public static function normalizarSiagie(mixed $siagieRaw): array
    {
        $codigo = self::limpiarCodigo($siagieRaw);
        if ($codigo === null) {
            return ['codigo_siagie' => null, 'error' => null];
        }

        if (! preg_match('/^[0-9]{14}$/', $codigo)) {
            return [
                'codigo_siagie' => $codigo,
                'error' => 'El código SIAGIE debe tener exactamente 14 dígitos numéricos.',
            ];
        }

        return ['codigo_siagie' => $codigo, 'error' => null];
    }

    public static function limpiarTexto(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        $texto = trim((string) $valor);

        return $texto === '' ? null : $texto;
    }

    public static function limpiarCodigo(mixed $valor): ?string
    {
        if ($valor === null) {
            return null;
        }

        if (is_int($valor)) {
            return (string) $valor;
        }

        if (is_float($valor) && floor($valor) === $valor) {
            return number_format($valor, 0, '', '');
        }

        $texto = trim((string) $valor);
        if ($texto !== '' && str_starts_with($texto, "'")) {
            $texto = trim(substr($texto, 1));
        }

        return $texto === '' ? null : $texto;
    }
}

<?php

namespace App\Modules\GestionTalleres\Support;

use Illuminate\Support\Str;

/**
 * El SIAGIE nombra las especialidades distinto a como las llama el colegio
 * (ej. «Electrónica Básica Industrial» = taller «Electrónica», código EBIN).
 * Esta tabla traduce el nombre del SIAGIE al código del taller, para que la importación
 * siga funcionando aunque el Administrador cambie el nombre visible del taller.
 */
final class EspecialidadesSiagie
{
    /** @var array<string, string> nombre SIAGIE (normalizado) => código de taller */
    private const CODIGO_POR_ESPECIALIDAD = [
        'construcciones metalicas' => 'CMET',
        'cuero y calzado' => 'CUCA',
        'diseno arquitectonico' => 'DARQ',
        'ebanisteria' => 'EBAN',
        'electricidad' => 'ELEC',
        'electronica basica industrial' => 'EBIN',
        'industria del vestido' => 'IVES',
        'joyeria' => 'JOYE',
        'mecanica automotriz' => 'MAUT',
        'mecanica de produccion' => 'MPRO',
    ];

    public static function codigoDe(string $especialidad): ?string
    {
        return self::CODIGO_POR_ESPECIALIDAD[self::normalizar($especialidad)] ?? null;
    }

    public static function normalizar(string $texto): string
    {
        $ascii = Str::ascii(mb_strtolower(trim($texto), 'UTF-8'));

        return trim(preg_replace('/\s+/', ' ', $ascii) ?? $ascii);
    }

    /**
     * @template T of array{codigo:string, nombre:string}
     *
     * @param  iterable<T>  $talleres
     * @return T|null
     */
    public static function buscar(string $texto, iterable $talleres): ?array
    {
        $objetivo = self::normalizar($texto);
        if ($objetivo === '') {
            return null;
        }
        $codigoSiagie = self::codigoDe($texto);

        foreach ($talleres as $t) {
            if (
                self::normalizar((string) $t['nombre']) === $objetivo
                || self::normalizar((string) $t['codigo']) === $objetivo
                || ($codigoSiagie !== null && strcasecmp((string) $t['codigo'], $codigoSiagie) === 0)
            ) {
                return $t;
            }
        }

        return null;
    }
}

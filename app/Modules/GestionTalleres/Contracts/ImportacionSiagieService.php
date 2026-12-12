<?php

namespace App\Modules\GestionTalleres\Contracts;

use Illuminate\Validation\ValidationException;

/**
 * API pública de Gestión de Talleres para importar el reporte SIAGIE «Estudiantes por grado, sección
 * y especialidad ocupacional» (un .xlsx por sección). Consume: sigi:carga-inicial.
 * Reutiliza la misma importación (y las mismas reglas) que la pantalla Importar Estudiantes.
 */
interface ImportacionSiagieService
{
    /**
     * Lee solo la cabecera del archivo: grado y sección que declara el SIAGIE y cuántas filas de alumnos trae.
     *
     * @return array{grado:?string, seccion:?string, filas:int}
     */
    public function leerCabecera(string $rutaArchivo): array;

    /**
     * Analiza el archivo sin guardar nada.
     *
     * @return array{lote_id:string, total_filas:int, validas:int, con_errores:int, observaciones:list<string>}
     *
     * @throws ValidationException
     */
    public function previsualizar(string $rutaArchivo, int $anioEscolarId): array;

    /**
     * Guarda las filas válidas de una vista previa (las filas con observaciones se omiten).
     *
     * @return array{matriculados_oficina:int, asignados_taller:int, cambios_taller:int, salidas_registradas:int, omitidos:int}
     *
     * @throws ValidationException
     */
    public function confirmar(string $loteId, int $usuarioId): array;
}

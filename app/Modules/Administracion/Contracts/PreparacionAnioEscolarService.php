<?php

namespace App\Modules\Administracion\Contracts;

use Illuminate\Validation\ValidationException;

/** API pública de Administración para preparar el año escolar de una base nueva. Consume: sigi:carga-inicial. */
interface PreparacionAnioEscolarService
{
    /**
     * Crea (si faltan) grados, catálogo de talleres, roles y permisos, el año escolar activo y sus secciones.
     * Es idempotente: repetirlo no duplica nada.
     *
     * @param  list<string>  $letrasSeccion  Letras de sección de cada grado (ej. ['A','B','C'])
     * @return array{id:int, anio:int, secciones_por_grado:int}
     *
     * @throws ValidationException si ya existe otro año activo distinto
     */
    public function preparar(int $anio, array $letrasSeccion): array;
}

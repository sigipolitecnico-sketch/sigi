<?php

namespace App\Modules\Administracion\Contracts;

/** API publica de Administracion para anio escolar y estructura. Consumen: Oficina, Talleres. */
interface AnioEscolarService
{
    /** @return array{id:int, anio:int, estado:string} */
    public function anioActivo(): array;

    /** @return array{id:int, anio:int, estado:string}|null */
    public function obtener(int $anioEscolarId): ?array;

    public function estaCerrado(int $anioEscolarId): bool;

    /** @return list<array{id:int, anio:int, estado:string}> */
    public function listarAnios(): array;

    /** @return list<array{id:int, numero:int, nombre:string}> grados activos ordenados del 1 al 5 */
    public function gradosActivos(): array;

    /** @return list<array{id:int, grado_id:int, grado_numero:int, grado:string, letra:string}> secciones activas del anio */
    public function seccionesDelAnio(int $anioEscolarId): array;

    /**
     * @param  list<int>  $seccionIds
     * @return array<int, array{id:int, anio_escolar_id:int, anio:int, grado_id:int, grado_numero:int, grado:string, letra:string, activo:bool}>
     */
    public function seccionesPorIds(array $seccionIds): array;
}

<?php

namespace App\Modules\Administracion\Contracts;

/** API publica del catalogo de talleres y asignacion de Jefes. Consumen: Talleres. */
interface TalleresCatalogoService
{
    /** @return list<array{id:int, codigo:string, nombre:string}> */
    public function talleresActivos(): array;

    /** @return list<int> ids de talleres que el usuario (Jefe) tiene vigentes en ese anio */
    public function talleresDeJefe(int $usuarioId, int $anioEscolarId): array;

    /**
     * @param  list<int>  $tallerIds
     * @return array<int, array{id:int, codigo:string, nombre:string, activo:bool}>
     */
    public function talleresPorIds(array $tallerIds): array;
}

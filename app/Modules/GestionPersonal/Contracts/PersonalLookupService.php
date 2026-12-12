<?php

namespace App\Modules\GestionPersonal\Contracts;

/** API publica de Personal. Consumen: Oficina (interesado en derivaciones; solo activos para elegir). */
interface PersonalLookupService
{
    /** @return list<array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}> */
    public function buscar(string $texto, bool $soloActivos = true): array;

    /** @return array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}|null */
    public function obtener(int $personalId): ?array;

    /**
     * Devuelve los campos desagregados de una ficha de Personal para recreacion controlada en consola.
     *
     * @return array{id:int, nombres:string, apellido_paterno:string, apellido_materno:?string, dni:?string, cargo:?string, activo:bool}|null
     */
    public function obtenerFichaDetallada(int $personalId): ?array;

    /**
     * @param  list<int>  $personalIds
     * @return array<int, array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}>
     */
    public function obtenerPorIds(array $personalIds): array;

    /** @return array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}|null */
    public function buscarPorDni(string $dni): ?array;

    /**
     * Crea o recupera una ficha activa para el alta inicial por consola en produccion.
     *
     * @param  array{nombres:string, apellido_paterno:string, apellido_materno?:?string, dni?:?string, cargo?:?string}  $datos
     * @return array{id:int, nombre_completo:string, dni:?string, cargo:?string, activo:bool}
     */
    public function asegurarFichaInicial(array $datos): array;

    public function existe(int $personalId): bool;

    public function estaActivo(int $personalId): bool;
}

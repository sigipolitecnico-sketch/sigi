<?php

namespace App\Modules\OficinaMatricula\Contracts;

/** API publica de lectura de Oficina. Consumen: Talleres. */
interface EstudiantesLookupService
{
    /**
     * @param  list<int>  $estudianteIds
     * @return array<int, array{
     *   id:int,
     *   nombre_completo:string,
     *   apellido_paterno:string,
     *   apellido_materno:?string,
     *   nombres:string,
     *   tipo_documento:?string,
     *   numero_documento:?string,
     *   codigo_siagie:?string
     * }>
     */
    public function estudiantes(array $estudianteIds): array;

    /** @return array{matricula_id:int, grado:string, seccion:string, seccion_id:int}|null */
    public function matriculaDe(int $estudianteId, int $anioEscolarId): ?array;

    /** @return array{apoderado_id:?int, apoderado:?string, tipo_documento:?string, numero_documento:?string, telefono:?string} */
    public function contactoApoderado(int $estudianteId): array;

    /**
     * @param  list<int>  $estudianteIds
     * @return array<int, array{apoderado_id:?int, apoderado:?string, tipo_documento:?string, numero_documento:?string, telefono:?string}>
     */
    public function contactosApoderados(array $estudianteIds): array;

    /** @return list<array{matricula_id:int, estudiante_id:int, seccion_id:int}> matriculas vigentes del anio */
    public function matriculasDelAnio(int $anioEscolarId): array;

    /**
     * Todas las matriculas no anuladas del anio escolar (matriculado, trasladado y retirado; excluye anulada).
     *
     * @return list<array{
     *   matricula_id:int,
     *   estudiante_id:int,
     *   seccion_id:int,
     *   grado_id:int,
     *   grado_numero:int,
     *   grado:string,
     *   seccion:string,
     *   estado:string
     * }>
     */
    public function matriculasNoAnuladasDelAnio(int $anioEscolarId): array;

    /**
     * @param  list<int>  $matriculaIds
     * @return array<int, array{matricula_id:int, estudiante_id:int, anio_escolar_id:int, seccion_id:int, grado_id:int, grado_numero:int, grado:string, seccion:string, tipo:string, estado:string}>
     */
    public function matriculasPorIds(array $matriculaIds): array;
}

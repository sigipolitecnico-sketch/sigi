<?php

namespace App\Modules\OficinaMatricula\Contracts;

/**
 * Talleres -> Oficina. Permite a Subdireccion de Talleres sincronizar matriculas
 * faltantes desde su propia importacion masiva y marcar o reactivar estudiantes
 * Trasladados / Retirados respetando el candado de anio escolar cerrado.
 */
interface SincronizacionMatriculaTalleresService
{
    /**
     * Busca sin efectos secundarios si una fila de importacion coincide con una ficha existente en Oficina
     * (detectando colision si codigo_siagie y numero_documento pertenecen a dos alumnos distintos).
     *
     * @return array{
     *   estudiante_id: ?int,
     *   nombre_completo: ?string,
     *   error_colision: ?string
     * }
     */
    public function buscarCoincidenciaParaImportacion(
        ?string $codigoSiagie,
        ?string $numeroDocumento,
        ?string $apellidoPaterno = null,
        ?string $apellidoMaterno = null,
        ?string $nombres = null,
        ?int $anioEscolarId = null,
    ): array;

    /**
     * Crea o actualiza la ficha del estudiante (sin duplicar por codigo_siagie, documento o nombre sin documento)
     * y asegura su matricula en el anio escolar y seccion indicados.
     *
     * @param  array{
     *   anio_escolar_id:int,
     *   seccion_id:int,
     *   apellido_paterno:string,
     *   apellido_materno:?string,
     *   nombres:string,
     *   tipo_documento:?string,
     *   numero_documento:?string,
     *   codigo_siagie:?string,
     *   estado_matricula:string,
     *   fecha_salida?:?string,
     *   motivo_salida?:?string
     * }  $datos
     * @return array{
     *   estudiante_id:int,
     *   matricula_id:int,
     *   seccion_id:int,
     *   grado_id:int,
     *   estado_matricula:string,
     *   matricula_nueva:bool
     * }
     */
    public function asegurarEstudianteYMatricula(array $datos): array;

    /**
     * Marca la matricula del estudiante en el anio abierto como 'trasladado' o 'retirado' con fecha.
     */
    public function registrarSalida(
        int $matriculaId,
        string $nuevoEstado,
        string $fechaSalida,
        string $motivo,
    ): void;

    /**
     * Revierte un estudiante marcado por error como 'trasladado' o 'retirado' de vuelta a 'matriculado',
     * unicamente mientras el anio escolar permanezca abierto.
     */
    public function reactivarMatricula(int $matriculaId, string $motivo): void;
}

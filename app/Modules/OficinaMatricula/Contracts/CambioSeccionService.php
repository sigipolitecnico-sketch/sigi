<?php

namespace App\Modules\OficinaMatricula\Contracts;

/**
 * Talleres -> Oficina. Cuando un estudiante cambia de taller, Talleres pide a Oficina
 * actualizar la seccion de la matricula. Oficina valida que sea el MISMO grado (nunca cambia de grado).
 */
interface CambioSeccionService
{
    public function cambiarSeccion(int $matriculaId, int $nuevaSeccionId, string $motivo, int $usuarioId): void;
}

<?php

namespace App\Modules\OficinaMatricula\Events;

/** Oficina -> Talleres: Talleres asigna especialidad ocupacional (si viene de SIAGIE) o hereda el ultimo taller cursado y genera las deudas vigentes. */
final class EstudianteMatriculado
{
    public function __construct(
        public readonly int $matriculaId,
        public readonly int $estudianteId,
        public readonly int $anioEscolarId,
        public readonly string $tipo, // nuevo | ratificacion | traslado
        public readonly ?int $gradoId = null,
        public readonly ?string $especialidadOcupacional = null,
        public readonly ?string $moduloFormativo = null,
    ) {}
}

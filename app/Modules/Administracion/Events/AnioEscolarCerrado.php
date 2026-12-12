<?php

namespace App\Modules\Administracion\Events;

/** Administracion -> todos: el anio pasa a solo lectura (salvo regularizacion de deuda). */
final class AnioEscolarCerrado
{
    public function __construct(public readonly int $anioEscolarId) {}
}

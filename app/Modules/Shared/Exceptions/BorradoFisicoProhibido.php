<?php

namespace App\Modules\Shared\Exceptions;

use LogicException;

final class BorradoFisicoProhibido extends LogicException
{
    public static function para(string $clase): self
    {
        return new self(
            "Prohibido eliminar fisicamente registros ({$clase}). "
            .'Usa desactivar, dar de baja o anular dejando trazabilidad.'
        );
    }
}

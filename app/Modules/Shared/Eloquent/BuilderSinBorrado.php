<?php

namespace App\Modules\Shared\Eloquent;

use App\Modules\Shared\Exceptions\BorradoFisicoProhibido;
use Illuminate\Database\Eloquent\Builder;

/** Bloquea Modelo::where(...)->delete() y ->forceDelete(). */
class BuilderSinBorrado extends Builder
{
    public function delete()
    {
        throw BorradoFisicoProhibido::para($this->getModel()::class);
    }

    public function forceDelete()
    {
        throw BorradoFisicoProhibido::para($this->getModel()::class);
    }
}

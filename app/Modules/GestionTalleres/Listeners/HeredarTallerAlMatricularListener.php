<?php

namespace App\Modules\GestionTalleres\Listeners;

use App\Modules\GestionTalleres\Services\ContinuidadTallerService;
use App\Modules\OficinaMatricula\Events\EstudianteMatriculado;

final class HeredarTallerAlMatricularListener
{
    public function __construct(
        private readonly ContinuidadTallerService $continuidadTaller,
    ) {}

    public function handle(EstudianteMatriculado $evento): void
    {
        $this->continuidadTaller->procesarMatricula($evento);
    }
}

<?php

namespace App\Modules\GestionTalleres\Providers;

use App\Modules\GestionTalleres\Console\Commands\ReintentarEvidenciasDriveCommand;
use App\Modules\GestionTalleres\Contracts\ImportacionSiagieService;
use App\Modules\GestionTalleres\Listeners\HeredarTallerAlMatricularListener;
use App\Modules\GestionTalleres\Models\ComunicacionApoderado;
use App\Modules\GestionTalleres\Models\ConceptoPago;
use App\Modules\GestionTalleres\Models\InscripcionTaller;
use App\Modules\GestionTalleres\Models\ModuloFormativo;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Policies\ComunicacionApoderadoPolicy;
use App\Modules\GestionTalleres\Policies\ConceptoPagoPolicy;
use App\Modules\GestionTalleres\Policies\InscripcionTallerPolicy;
use App\Modules\GestionTalleres\Policies\ModuloFormativoPolicy;
use App\Modules\GestionTalleres\Policies\PagoEstudiantePolicy;
use App\Modules\GestionTalleres\Services\ImportacionSiagieArchivoService;
use App\Modules\OficinaMatricula\Events\EstudianteMatriculado;
use App\Modules\Shared\Providers\ModuloServiceProvider;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;

final class GestionTalleresServiceProvider extends ModuloServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ImportacionSiagieService::class, ImportacionSiagieArchivoService::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(ModuloFormativo::class, ModuloFormativoPolicy::class);
        Gate::policy(ConceptoPago::class, ConceptoPagoPolicy::class);
        Gate::policy(InscripcionTaller::class, InscripcionTallerPolicy::class);
        Gate::policy(PagoEstudiante::class, PagoEstudiantePolicy::class);
        Gate::policy(ComunicacionApoderado::class, ComunicacionApoderadoPolicy::class);

        Event::listen(EstudianteMatriculado::class, HeredarTallerAlMatricularListener::class);

        if ($this->app->runningInConsole()) {
            $this->commands([ReintentarEvidenciasDriveCommand::class]);
        }
    }

    protected function rutaBase(): string
    {
        return dirname(__DIR__);
    }
}

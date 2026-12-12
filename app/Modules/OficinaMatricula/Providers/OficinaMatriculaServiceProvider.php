<?php

namespace App\Modules\OficinaMatricula\Providers;

use App\Modules\OficinaMatricula\Contracts\CambioSeccionService;
use App\Modules\OficinaMatricula\Contracts\EstudiantesLookupService;
use App\Modules\OficinaMatricula\Contracts\SincronizacionMatriculaTalleresService;
use App\Modules\OficinaMatricula\Models\Apoderado;
use App\Modules\OficinaMatricula\Models\DerivacionDocumento;
use App\Modules\OficinaMatricula\Models\Estudiante;
use App\Modules\OficinaMatricula\Models\Matricula;
use App\Modules\OficinaMatricula\Policies\ApoderadoPolicy;
use App\Modules\OficinaMatricula\Policies\DerivacionDocumentoPolicy;
use App\Modules\OficinaMatricula\Policies\EstudiantePolicy;
use App\Modules\OficinaMatricula\Policies\MatriculaPolicy;
use App\Modules\OficinaMatricula\Services\CambioSeccionMatriculaService;
use App\Modules\OficinaMatricula\Services\EstudiantesConsultaService;
use App\Modules\OficinaMatricula\Services\SincronizacionMatriculaTalleresOficinaService;
use App\Modules\Shared\Providers\ModuloServiceProvider;
use Illuminate\Support\Facades\Gate;

final class OficinaMatriculaServiceProvider extends ModuloServiceProvider
{
    public function register(): void
    {
        $this->app->bind(EstudiantesLookupService::class, EstudiantesConsultaService::class);
        $this->app->bind(CambioSeccionService::class, CambioSeccionMatriculaService::class);
        $this->app->bind(SincronizacionMatriculaTalleresService::class, SincronizacionMatriculaTalleresOficinaService::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Estudiante::class, EstudiantePolicy::class);
        Gate::policy(Apoderado::class, ApoderadoPolicy::class);
        Gate::policy(Matricula::class, MatriculaPolicy::class);
        Gate::policy(DerivacionDocumento::class, DerivacionDocumentoPolicy::class);
    }

    protected function rutaBase(): string
    {
        return dirname(__DIR__);
    }
}

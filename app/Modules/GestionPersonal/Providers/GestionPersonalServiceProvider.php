<?php

namespace App\Modules\GestionPersonal\Providers;

use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\GestionPersonal\Policies\PersonalPolicy;
use App\Modules\GestionPersonal\Services\PersonalConsultaService;
use App\Modules\Shared\Providers\ModuloServiceProvider;
use Illuminate\Support\Facades\Gate;

final class GestionPersonalServiceProvider extends ModuloServiceProvider
{
    public function register(): void
    {
        $this->app->bind(PersonalLookupService::class, PersonalConsultaService::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Personal::class, PersonalPolicy::class);
    }

    protected function rutaBase(): string
    {
        return dirname(__DIR__);
    }
}

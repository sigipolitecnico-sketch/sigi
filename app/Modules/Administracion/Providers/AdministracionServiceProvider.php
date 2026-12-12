<?php

namespace App\Modules\Administracion\Providers;

use App\Modules\Administracion\Console\Commands\CrearAdministradorCommand;
use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\Administracion\Contracts\PreparacionAnioEscolarService;
use App\Modules\Administracion\Contracts\TalleresCatalogoService;
use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Policies\AnioEscolarPolicy;
use App\Modules\Administracion\Policies\TallerPolicy;
use App\Modules\Administracion\Policies\UsuarioPolicy;
use App\Modules\Administracion\Services\AnioEscolarConsultaService;
use App\Modules\Administracion\Services\PrepararAnioEscolarService;
use App\Modules\Administracion\Services\TalleresCatalogoConsultaService;
use App\Modules\Shared\Providers\ModuloServiceProvider;
use Illuminate\Support\Facades\Gate;

final class AdministracionServiceProvider extends ModuloServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AnioEscolarService::class, AnioEscolarConsultaService::class);
        $this->app->bind(TalleresCatalogoService::class, TalleresCatalogoConsultaService::class);
        $this->app->bind(PreparacionAnioEscolarService::class, PrepararAnioEscolarService::class);
    }

    public function boot(): void
    {
        parent::boot();

        Gate::policy(Usuario::class, UsuarioPolicy::class);
        Gate::policy(AnioEscolar::class, AnioEscolarPolicy::class);
        Gate::policy(Taller::class, TallerPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([
                CrearAdministradorCommand::class,
            ]);
        }
    }

    protected function rutaBase(): string
    {
        return dirname(__DIR__);
    }
}

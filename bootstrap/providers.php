<?php

use App\Modules\Administracion\Providers\AdministracionServiceProvider;
use App\Modules\GestionPersonal\Providers\GestionPersonalServiceProvider;
use App\Modules\GestionTalleres\Providers\GestionTalleresServiceProvider;
use App\Modules\OficinaMatricula\Providers\OficinaMatriculaServiceProvider;
use App\Modules\Shared\Providers\SharedServiceProvider;
use App\Providers\AppServiceProvider;

// Shared SIEMPRE primero (registra macros de Blueprint usadas por las migraciones).
return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    AdministracionServiceProvider::class,
    GestionPersonalServiceProvider::class,
    OficinaMatriculaServiceProvider::class,
    GestionTalleresServiceProvider::class,
];

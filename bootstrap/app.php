<?php

use App\Http\Middleware\HandleInertiaRequests;
use App\Modules\Shared\Http\Middleware\InicializarContextoSesion;
use App\Modules\Shared\Http\Middleware\VerificarAnioEditable;
use App\Modules\Shared\Http\Middleware\VerificarCuentaActiva;
use Illuminate\Auth\Middleware\Authorize;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        // Detrás de un proxy (Nginx/Apache del servidor -> contenedor) respeta HTTPS y la IP real
        $middleware->trustProxies(at: '*');
        $middleware->redirectGuestsTo(fn () => route('login'));
        $middleware->redirectUsersTo(fn () => route('panel'));

        $middleware->web(append: [
            VerificarCuentaActiva::class,
            InicializarContextoSesion::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        $middleware->alias([
            'anio.editable' => VerificarAnioEditable::class,
        ]);

        $middleware->prependToPriorityList(Authorize::class, InicializarContextoSesion::class);
        $middleware->prependToPriorityList(InicializarContextoSesion::class, VerificarCuentaActiva::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

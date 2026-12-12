<?php

namespace App\Modules\Shared\Http\Middleware;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\ContextoSesionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class InicializarContextoSesion
{
    public function __construct(
        private readonly ContextoSesionService $contextoSesion,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario instanceof Usuario) {
            $this->contextoSesion->asegurarContexto($request, $usuario);
        }

        return $next($request);
    }
}

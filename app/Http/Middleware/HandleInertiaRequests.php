<?php

namespace App\Http\Middleware;

use App\Modules\Administracion\Services\ContextoSesionService;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    protected $rootView = 'app';

    public function __construct(
        private readonly ContextoSesionService $contextoSesion,
    ) {}

    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name', 'SIGI'),
            'csrf_token' => fn () => csrf_token(),
            ...$this->contextoSesion->datosCompartidos($request),
            'flash' => [
                'exito' => fn () => $request->session()->get('exito'),
                'error' => fn () => $request->session()->get('error'),
            ],
        ];
    }
}

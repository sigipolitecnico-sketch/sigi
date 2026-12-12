<?php

namespace App\Modules\Shared\Http\Middleware;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Candado central anio.editable (AGENTS.md seccion 5):
 *  - En modulos anuales, cuando el anio escolar objetivo/seleccionado esta 'cerrado',
 *    toda operacion de escritura queda bloqueada (403).
 *  - Unica excepcion permitida: rutas marcadas con 'anio.editable:talleres.pagos.regularizar_cerrado'
 *    cuando el usuario posee ese permiso en su rol_activo (Subdirectora de Talleres).
 */
final class VerificarAnioEditable
{
    private const PERMISO_EXCEPCION_CERRADO = 'talleres.pagos.regularizar_cerrado';

    public function __construct(
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    public function handle(Request $request, Closure $next, ?string $permisoExcepcion = null): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $anioId = $this->resolverAnioEscolarId($request);

        if ($anioId !== null && $this->anioEscolarService->estaCerrado($anioId)) {
            $permiteRegularizar = $permisoExcepcion === self::PERMISO_EXCEPCION_CERRADO
                && $request->user()?->can(self::PERMISO_EXCEPCION_CERRADO) === true;

            if (! $permiteRegularizar) {
                abort(403, 'El año escolar seleccionado está cerrado y es de solo lectura.');
            }
        }

        return $next($request);
    }

    private function resolverAnioEscolarId(Request $request): ?int
    {
        $desdeRuta = $request->route('anio_escolar_id') ?? $request->route('anioEscolar');
        if (is_numeric($desdeRuta)) {
            return (int) $desdeRuta;
        }
        if (is_object($desdeRuta) && isset($desdeRuta->id)) {
            return (int) $desdeRuta->id;
        }

        if ($request->filled('anio_escolar_id') && is_numeric($request->input('anio_escolar_id'))) {
            return (int) $request->input('anio_escolar_id');
        }

        $enSesion = $request->session()->get('anio_escolar_id');
        if (is_numeric($enSesion) && (int) $enSesion > 0) {
            return (int) $enSesion;
        }

        $activo = $this->anioEscolarService->anioActivo();

        return ($activo['id'] ?? 0) > 0 ? (int) $activo['id'] : null;
    }
}

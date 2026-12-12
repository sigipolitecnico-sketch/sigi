<?php

namespace App\Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware global para cuentas autenticadas:
 *  - Rechaza cuentas inactivas, bloqueadas (bloqueado_en) o sin roles vigentes.
 *  - Invalida sesiones iniciadas antes de cierre_forzado_en.
 */
final class VerificarCuentaActiva
{
    public function handle(Request $request, Closure $next): Response
    {
        $usuario = $request->user();

        if ($usuario === null) {
            return $next($request);
        }

        $usuario->refresh();

        if (! $usuario->activo || $usuario->bloqueado_en !== null || $usuario->roles()->count() === 0) {
            return $this->invalidarYRedirigir(
                $request,
                'Su cuenta se encuentra deshabilitada o bloqueada. Comuníquese con el Administrador del Sistema.',
            );
        }

        if ($this->sesionFueInvalidadaPorCierreForzado($request, $usuario)) {
            return $this->invalidarYRedirigir(
                $request,
                'Su sesión fue cerrada por disposición del Administrador. Inicie sesión nuevamente.',
            );
        }

        if (! $request->session()->has('sesion_iniciada_en')) {
            $request->session()->put([
                'sesion_iniciada_en' => now()->getTimestamp(),
                'cierre_forzado_conocido' => $usuario->cierre_forzado_en?->getTimestamp(),
            ]);
        }

        return $next($request);
    }

    private function sesionFueInvalidadaPorCierreForzado(Request $request, object $usuario): bool
    {
        if ($usuario->cierre_forzado_en === null) {
            return false;
        }

        $cierreTs = $usuario->cierre_forzado_en->getTimestamp();

        if (! $request->session()->has('sesion_iniciada_en')) {
            $ultimoAccesoTs = $usuario->ultimo_acceso_en?->getTimestamp();

            return $ultimoAccesoTs === null || $cierreTs >= $ultimoAccesoTs;
        }

        $iniciadaTs = (int) $request->session()->get('sesion_iniciada_en');
        if ($cierreTs > $iniciadaTs) {
            return true;
        }

        $cierreConocido = $request->session()->get('cierre_forzado_conocido');

        return $cierreTs >= $iniciadaTs && $cierreConocido !== $cierreTs;
    }

    private function invalidarYRedirigir(Request $request, string $mensaje): Response
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->withErrors(['usuario' => $mensaje]);
    }
}

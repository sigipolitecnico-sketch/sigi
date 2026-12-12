<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\Usuario;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class AutenticacionService
{
    public function __construct(
        private readonly ContextoSesionService $contextoSesion,
    ) {}

    public function autenticar(Request $request, string $identificador, string $password): Usuario
    {
        $llaveThrottle = Str::lower(trim($identificador)).'|'.$request->ip();

        if (RateLimiter::tooManyAttempts($llaveThrottle, 5)) {
            $segundos = RateLimiter::availableIn($llaveThrottle);
            throw ValidationException::withMessages([
                'usuario' => "Demasiados intentos fallidos. Intente nuevamente en {$segundos} segundos.",
            ]);
        }

        $identificadorLimpio = trim($identificador);
        $usuario = $this->buscarUsuario($identificadorLimpio);

        if ($usuario === null || ! Hash::check($password, $usuario->password)) {
            RateLimiter::hit($llaveThrottle, 60);

            throw ValidationException::withMessages([
                'usuario' => 'Las credenciales ingresadas no son válidas.',
            ]);
        }

        if (! $usuario->activo || $usuario->bloqueado_en !== null || $usuario->roles()->count() === 0) {
            RateLimiter::hit($llaveThrottle, 60);

            throw ValidationException::withMessages([
                'usuario' => 'Su cuenta se encuentra deshabilitada o bloqueada. Comuníquese con el Administrador del Sistema.',
            ]);
        }

        RateLimiter::clear($llaveThrottle);

        $ahora = now();
        Usuario::query()->whereKey($usuario->id)->update(['ultimo_acceso_en' => $ahora]);
        $usuario->refresh();

        Auth::guard('web')->login($usuario);
        $request->session()->regenerate();

        $request->session()->put([
            'sesion_iniciada_en' => $ahora->getTimestamp(),
            'cierre_forzado_conocido' => $usuario->cierre_forzado_en?->getTimestamp(),
        ]);

        $this->contextoSesion->asegurarContexto($request, $usuario);

        AuditoriaService::registrar('login', $usuario, null, ['usuario' => $usuario->usuario]);

        return $usuario;
    }

    public function cerrarSesion(Request $request): void
    {
        /** @var Usuario|null $usuario */
        $usuario = $request->user();

        if ($usuario !== null) {
            AuditoriaService::registrar('logout', $usuario);
        }

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    private function buscarUsuario(string $identificador): ?Usuario
    {
        $porUsuario = Usuario::query()->where('usuario', $identificador)->first();
        if ($porUsuario !== null) {
            return $porUsuario;
        }

        return null;
    }
}

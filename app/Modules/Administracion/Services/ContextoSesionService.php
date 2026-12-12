<?php

namespace App\Modules\Administracion\Services;

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

final class ContextoSesionService
{
    /**
     * Inicializa o repara rol_activo y anio_escolar_id en la sesion actual.
     */
    public function asegurarContexto(Request $request, Usuario $usuario): void
    {
        $rolesAsignados = $this->rolesOrdenadosDelUsuario($usuario);
        $rolEnSesion = $request->session()->get('rol_activo');

        if (! is_string($rolEnSesion) || ! in_array($rolEnSesion, $rolesAsignados, true)) {
            if ($rolesAsignados !== []) {
                $request->session()->put('rol_activo', $rolesAsignados[0]);
            } else {
                $request->session()->forget('rol_activo');
            }
        }

        $anioEnSesion = (int) $request->session()->get('anio_escolar_id', 0);
        if ($anioEnSesion <= 0 || ! AnioEscolar::query()->whereKey($anioEnSesion)->exists()) {
            $defecto = AnioEscolar::query()->where('estado', 'activo')->first()
                ?? AnioEscolar::query()->orderByDesc('anio')->first();

            if ($defecto !== null) {
                $request->session()->put('anio_escolar_id', (int) $defecto->id);
            } else {
                $request->session()->forget('anio_escolar_id');
            }
        }
    }

    public function cambiarRolActivo(Request $request, Usuario $usuario, string $nuevoRol): void
    {
        $usuario->unsetRelation('roles');

        if (! array_key_exists($nuevoRol, Permisos::ROLES) || ! $usuario->hasRole($nuevoRol)) {
            throw ValidationException::withMessages([
                'rol' => 'No tiene asignado el rol seleccionado.',
            ]);
        }

        $request->session()->put('rol_activo', $nuevoRol);
    }

    public function cambiarAnioEscolar(Request $request, int $anioEscolarId): void
    {
        if (! AnioEscolar::query()->whereKey($anioEscolarId)->exists()) {
            throw ValidationException::withMessages([
                'anio_escolar_id' => 'El año escolar seleccionado no existe.',
            ]);
        }

        $request->session()->put('anio_escolar_id', $anioEscolarId);
    }

    /**
     * Ruta principal sugerida segun los permisos efectivos del rol activo.
     */
    public function rutaInicialPara(Usuario $usuario): string
    {
        return match (true) {
            $usuario->can('administracion.usuarios.gestionar') => route('administracion.index'),
            $usuario->can('matricula.ver'), $usuario->can('derivacion.ver') => route('oficina.index'),
            $usuario->can('personal.ver') => route('personal.index'),
            $usuario->can('talleres.ver_todos'), $usuario->can('talleres.ver_asignados') => route('talleres.index'),
            default => route('panel'),
        };
    }

    /**
     * Datos compartidos con Inertia para el layout institucional y permisos en cliente.
     *
     * @return array<string, mixed>
     */
    public function datosCompartidos(Request $request): array
    {
        /** @var Usuario|null $usuario */
        $usuario = $request->user();

        if ($usuario === null) {
            return [
                'auth' => [
                    'user' => null,
                    'rol_activo' => null,
                    'rol_activo_etiqueta' => null,
                    'roles_disponibles' => [],
                    'permisos' => [],
                ],
                'contexto' => [
                    'anio_actual' => null,
                    'anios_escolares' => [],
                    'anio_cerrado' => false,
                ],
            ];
        }

        $rolesCodigos = $this->rolesOrdenadosDelUsuario($usuario);
        $rolActivo = $usuario->rolActivo();

        $rolesDisponibles = array_map(
            fn (string $codigo) => [
                'codigo' => $codigo,
                'nombre' => Permisos::ROLES[$codigo] ?? $codigo,
            ],
            $rolesCodigos,
        );

        $permisosEfectivos = [];
        if ($rolActivo !== null) {
            foreach (Permisos::todosLosPermisos() as $permiso) {
                if ($usuario->can($permiso)) {
                    $permisosEfectivos[] = $permiso;
                }
            }
        }

        $anios = AnioEscolar::query()
            ->orderByDesc('anio')
            ->get(['id', 'anio', 'estado'])
            ->map(fn (AnioEscolar $a) => [
                'id' => (int) $a->id,
                'anio' => (int) $a->anio,
                'estado' => (string) $a->estado,
            ])
            ->values()
            ->all();

        $anioIdSesion = (int) $request->session()->get('anio_escolar_id', 0);
        $anioActual = collect($anios)->firstWhere('id', $anioIdSesion)
            ?? collect($anios)->firstWhere('estado', 'activo')
            ?? ($anios[0] ?? null);

        return [
            'auth' => [
                'user' => [
                    'id' => (int) $usuario->id,
                    'usuario' => (string) $usuario->usuario,
                    'nombre_encargado' => (string) ($usuario->nombre_encargado ?? $usuario->usuario),
                ],
                'rol_activo' => $rolActivo,
                'rol_activo_etiqueta' => $rolActivo !== null ? (Permisos::ROLES[$rolActivo] ?? $rolActivo) : null,
                'roles_disponibles' => $rolesDisponibles,
                'permisos' => $permisosEfectivos,
            ],
            'contexto' => [
                'anio_actual' => $anioActual,
                'anios_escolares' => $anios,
                'anio_cerrado' => ($anioActual['estado'] ?? null) === 'cerrado',
            ],
        ];
    }

    /**
     * @return list<string>
     */
    public function rolesOrdenadosDelUsuario(Usuario $usuario): array
    {
        $nombresAsignados = $usuario->roles->pluck('name')->all();
        $ordenOficial = array_keys(Permisos::ROLES);

        $ordenados = array_values(array_filter(
            $ordenOficial,
            fn (string $rol) => in_array($rol, $nombresAsignados, true),
        ));

        foreach ($nombresAsignados as $extra) {
            if (! in_array($extra, $ordenados, true)) {
                $ordenados[] = $extra;
            }
        }

        return $ordenados;
    }
}

<?php

namespace App\Modules\Administracion\Database\Seeders;

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\AsignacionJefeTaller;
use App\Modules\Administracion\Models\Grado;
use App\Modules\Administracion\Models\Seccion;
use App\Modules\Administracion\Models\Taller;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Contracts\PersonalLookupService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

final class EstructuraYUsuariosDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local')) {
            return;
        }

        /** @var PersonalLookupService $personalLookup */
        $personalLookup = app(PersonalLookupService::class);

        // 1. Ciclo completo de anios escolares: 2024 (cerrado), 2025 (cerrado), 2026 (activo), 2027 (planificado)
        $anio2024 = AnioEscolar::updateOrCreate(
            ['anio' => 2024],
            [
                'estado' => 'cerrado',
                'fecha_apertura' => '2024-03-04',
                'fecha_cierre' => '2024-12-23',
            ],
        );
        $anio2025 = AnioEscolar::updateOrCreate(
            ['anio' => 2025],
            [
                'estado' => 'cerrado',
                'fecha_apertura' => '2025-03-03',
                'fecha_cierre' => '2025-12-22',
            ],
        );
        $anio2026 = AnioEscolar::firstOrCreate(
            ['anio' => 2026],
            [
                'estado' => 'activo',
                'fecha_apertura' => '2026-03-02',
            ],
        );
        AnioEscolar::updateOrCreate(
            ['anio' => 2027],
            [
                'estado' => 'planificado',
                'fecha_apertura' => '2027-03-01',
            ],
        );

        // 2. Secciones A..E para los 5 grados en 2024, 2025 y 2026
        $grados = Grado::query()->orderBy('numero')->get();
        foreach ([$anio2024, $anio2025, $anio2026] as $anio) {
            foreach ($grados as $grado) {
                foreach (['A', 'B', 'C', 'D', 'E'] as $letra) {
                    Seccion::firstOrCreate(
                        [
                            'anio_escolar_id' => $anio->id,
                            'grado_id' => $grado->id,
                            'letra' => $letra,
                        ],
                        ['activo' => true],
                    );
                }
            }
        }

        // 3. Usuarios por rol faciles de recordar (clave: 123456)
        $cuentasDemo = [
            [
                'dni' => '29410011',
                'usuario' => 'subdirectora',
                'roles' => [Permisos::ROL_SUBDIRECTORA],
                'activo' => true,
            ],
            [
                'dni' => '29410012',
                'usuario' => 'oficinista',
                'roles' => [Permisos::ROL_OFICINISTA],
                'activo' => true,
            ],
            [
                'dni' => '29410021',
                'usuario' => 'jefe.carp',
                'roles' => [Permisos::ROL_JEFE_TALLER],
                'activo' => true,
            ],
            [
                'dni' => '29410022',
                'usuario' => 'jefe.comp',
                'roles' => [Permisos::ROL_JEFE_TALLER],
                'activo' => true,
            ],
            [
                'dni' => '29410023',
                'usuario' => 'jefe.elec',
                'roles' => [Permisos::ROL_JEFE_TALLER],
                'activo' => true,
            ],
            [
                'dni' => '29410024',
                'usuario' => 'jefe.ind',
                'roles' => [Permisos::ROL_JEFE_TALLER],
                'activo' => true,
            ],
            [
                'dni' => '29410025',
                'usuario' => 'jefe.metal',
                'roles' => [Permisos::ROL_JEFE_TALLER],
                'activo' => true,
            ],
            [
                'dni' => '29410026',
                'usuario' => 'coordinador',
                'roles' => [Permisos::ROL_OFICINISTA, Permisos::ROL_JEFE_TALLER],
                'activo' => true,
            ],
            [
                'dni' => '29410040',
                'usuario' => 'cesado',
                'roles' => [Permisos::ROL_JEFE_TALLER],
                'activo' => false,
                'bloqueado' => true,
            ],
        ];

        $usuariosPorLogin = [];
        $admin = Usuario::query()->where('usuario', 'admin')->first();

        foreach ($cuentasDemo as $cfg) {
            // El nombre del encargado se toma de la ficha demo solo como texto (las cuentas ya no se vinculan a Personal)
            $ficha = $personalLookup->buscarPorDni($cfg['dni']);

            $esBloqueado = (bool) ($cfg['bloqueado'] ?? false);

            $usuario = Usuario::updateOrCreate(
                ['usuario' => $cfg['usuario']],
                [
                    'nombre_encargado' => $ficha['nombre_completo'] ?? ucfirst(str_replace('.', ' ', $cfg['usuario'])),
                    'password' => '123456',
                    'activo' => $cfg['activo'],
                    'bloqueado_en' => $esBloqueado ? now()->subDays(20) : null,
                    'motivo_bloqueo' => $esBloqueado ? 'manual' : null,
                ],
            );

            foreach ($cfg['roles'] as $rol) {
                $usuario->assignRole($rol);

                $vigente = DB::table('historial_roles_usuario')
                    ->where('usuario_id', $usuario->id)
                    ->where('rol', $rol)
                    ->whereNull('fecha_fin')
                    ->exists();

                if (! $vigente) {
                    DB::table('historial_roles_usuario')->insert([
                        'usuario_id' => $usuario->id,
                        'rol' => $rol,
                        'fecha_inicio' => now()->subMonths(6),
                        'asignado_por' => $admin?->id,
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
            }

            $usuariosPorLogin[$cfg['usuario']] = $usuario;
        }

        // 4. Asignacion de Jefes de Taller en 2025 y 2026 cubriendo los 10 talleres
        $talleresPorCodigo = Taller::query()->get()->keyBy('codigo');
        $mapaAsignaciones = [
            'EBAN' => 'jefe.carp',
            'DARQ' => 'jefe.carp',
            'EBIN' => 'jefe.comp',
            'JOYE' => 'jefe.comp',
            'ELEC' => 'jefe.elec',
            'MAUT' => 'jefe.elec',
            'CUCA' => 'jefe.ind',
            'IVES' => 'jefe.ind',
            'CMET' => 'jefe.metal',
            'MPRO' => 'jefe.metal',
        ];

        foreach ($mapaAsignaciones as $codigo => $loginJefe) {
            $taller = $talleresPorCodigo->get($codigo);
            $jefe = $usuariosPorLogin[$loginJefe] ?? null;
            if (! $taller || ! $jefe) {
                continue;
            }

            foreach ([$anio2025, $anio2026] as $anio) {
                $existeVigente = AsignacionJefeTaller::query()
                    ->where('anio_escolar_id', $anio->id)
                    ->where('taller_id', $taller->id)
                    ->whereNull('fecha_fin')
                    ->exists();

                if (! $existeVigente) {
                    AsignacionJefeTaller::create([
                        'anio_escolar_id' => $anio->id,
                        'taller_id' => $taller->id,
                        'usuario_id' => $jefe->id,
                        'fecha_inicio' => "{$anio->anio}-03-01",
                        'motivo' => "Designación oficial de jefatura técnica {$anio->anio}",
                    ]);
                }
            }
        }

        // Autenticar cuenta de referencia para que los seeders siguientes registren autoria sin leer tablas ajenas
        $cuentaReferencia = $usuariosPorLogin['subdirectora'] ?? $admin;
        if ($cuentaReferencia) {
            Auth::login($cuentaReferencia);
        }
    }
}

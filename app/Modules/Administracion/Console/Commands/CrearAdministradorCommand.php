<?php

namespace App\Modules\Administracion\Console\Commands;

use App\Modules\Administracion\Database\Seeders\GradosSeeder;
use App\Modules\Administracion\Database\Seeders\RolesPermisosSeeder;
use App\Modules\Administracion\Database\Seeders\TalleresSeeder;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Services\CrearUsuarioService;
use App\Modules\Administracion\Support\Permisos;
use Illuminate\Console\Command;
use Illuminate\Validation\ValidationException;
use Spatie\Permission\Models\Role;

final class CrearAdministradorCommand extends Command
{
    protected $signature = 'sigi:crear-administrador
        {--nombre= : Nombre de la persona encargada de la cuenta}
        {--nombres= : (compatibilidad) Nombres; se une con --apellido-paterno si no se usa --nombre}
        {--apellido-paterno= : (compatibilidad) Apellido paterno}
        {--usuario= : Nombre de usuario de acceso}
        {--password= : Contraseña inicial}
        {--todos-los-roles : Asigna todos los roles institucionales para facilitar la puesta en marcha inicial}';

    protected $description = 'Crea la cuenta real del Administrador del Sistema (sin ficha de Personal) para producción';

    public function handle(CrearUsuarioService $crearUsuarioService): int
    {
        if (Role::query()->where('name', Permisos::ROL_ADMIN)->doesntExist()) {
            $this->callSilent(GradosSeeder::class);
            $this->callSilent(TalleresSeeder::class);
            $this->callSilent(RolesPermisosSeeder::class);
        }

        $nombre = trim((string) ($this->option('nombre')
            ?: trim(((string) $this->option('nombres')).' '.((string) $this->option('apellido-paterno')))));
        if ($nombre === '') {
            $nombre = trim((string) $this->ask('Nombre de la persona encargada'));
        }
        if (mb_strlen($nombre) < 3) {
            $this->error('Escriba el nombre de la persona encargada de la cuenta.');

            return self::FAILURE;
        }

        $login = trim((string) ($this->option('usuario') ?: $this->ask('Nombre de usuario de acceso', 'admin')));
        if ($login === '') {
            $this->error('El nombre de usuario es obligatorio.');

            return self::FAILURE;
        }

        if (Usuario::query()->where('usuario', $login)->exists()) {
            $this->error("El nombre de usuario '{$login}' ya existe en el sistema.");

            return self::FAILURE;
        }

        $password = (string) ($this->option('password') ?: $this->secret('Contraseña inicial (mínimo 8 caracteres)'));
        if (mb_strlen($password) < 8) {
            $this->error('La contraseña del Administrador debe tener al menos 8 caracteres.');

            return self::FAILURE;
        }

        if (! app()->environment(['local', 'testing']) && strtolower($login) === 'admin' && $password === 'admin') {
            $this->error('Por seguridad está prohibido usar credenciales por defecto (admin/admin) fuera de local o testing.');

            return self::FAILURE;
        }

        $rolesAsignar = $this->option('todos-los-roles')
            ? array_keys(Permisos::ROLES)
            : [Permisos::ROL_ADMIN];

        try {
            $creado = $crearUsuarioService->ejecutar([
                'nombre_encargado' => $nombre,
                'usuario' => $login,
                'password' => $password,
                'roles' => $rolesAsignar,
            ]);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $mensajes) {
                foreach ($mensajes as $m) {
                    $this->error($m);
                }
            }

            return self::FAILURE;
        }

        $this->info("Administrador creado correctamente: usuario '{$creado->usuario}' ({$nombre}).");

        return self::SUCCESS;
    }
}

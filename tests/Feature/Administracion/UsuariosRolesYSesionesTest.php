<?php

use App\Modules\Administracion\Models\HistorialRolUsuario;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
    $this->admin = Usuario::query()->where('usuario', 'admin')->firstOrFail();
});

it('crea cuentas sin ficha de Personal escribiendo el nombre del encargado y solo permite entrar con el nombre de usuario', function () {
    // Exige el nombre del encargado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.store'), [
            'usuario' => 'rflores',
            'password' => 'ClaveInicial99',
            'roles' => [Permisos::ROL_OFICINISTA],
        ])
        ->assertSessionHasErrors('nombre_encargado');

    // Crea cuenta valida con multiples roles iniciales, sin ficha de Personal
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.store'), [
            'nombre_encargado' => 'Rosa María Flores Cáceres',
            'usuario' => 'rflores',
            'password' => 'ClaveInicial99',
            'roles' => [Permisos::ROL_OFICINISTA, Permisos::ROL_SUBDIRECTORA],
        ])
        ->assertRedirect();

    $creado = Usuario::query()->where('usuario', 'rflores')->firstOrFail();
    expect($creado->personal_id)->toBeNull()
        ->and($creado->nombre_encargado)->toBe('Rosa María Flores Cáceres')
        ->and(Hash::check('ClaveInicial99', $creado->password))->toBeTrue()
        ->and($creado->hasRole(Permisos::ROL_OFICINISTA))->toBeTrue()
        ->and($creado->hasRole(Permisos::ROL_SUBDIRECTORA))->toBeTrue()
        ->and(HistorialRolUsuario::query()->where('usuario_id', $creado->id)->whereNull('fecha_fin')->count())->toBe(2);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get(route('administracion.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Administracion/Index'));

    // Busca por el nombre del encargado
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get(route('administracion.usuarios.index', ['buscar' => 'Flores']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Administracion/Usuarios/Index')
            ->has('usuarios.data', 1)
            ->where('usuarios.data.0.nombre_encargado', 'Rosa María Flores Cáceres')
            ->missing('personalDisponible')
        );

    // Ya no existe la busqueda de fichas de Personal para crear cuentas
    $this->actingAs($this->admin)->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->get('/administracion/usuarios/personal-disponible')->assertNotFound();

    // Entra con su nombre de usuario
    auth()->logout();
    $this->post('/login', ['usuario' => 'rflores', 'password' => 'ClaveInicial99'])
        ->assertRedirect(route('oficina.index'));
});

it('ya no permite entrar con DNI en lugar del nombre de usuario', function () {
    $ficha = Personal::create(['nombres' => 'Luz', 'apellido_paterno' => 'Paz', 'dni' => '44556677', 'activo' => true]);
    $u = Usuario::create(['personal_id' => $ficha->id, 'nombre_encargado' => 'Luz Paz', 'usuario' => 'lpaz', 'password' => 'ClaveInicial99', 'activo' => true]);
    $u->assignRole(Permisos::ROL_OFICINISTA);

    $this->from('/login')->post('/login', ['usuario' => '44556677', 'password' => 'ClaveInicial99'])
        ->assertRedirect('/login');
    $this->assertGuest();
});

it('gestiona ciclo completo de multiples roles cerrando historial con fecha_fin y bloqueando con sin_roles al quedar en cero', function () {
    $ficha = Personal::create(['nombres' => 'Luis', 'apellido_paterno' => 'Vargas', 'dni' => '45123698']);
    $usuario = Usuario::create([
        'personal_id' => $ficha->id,
        'usuario' => 'lvargas',
        'password' => 'secreto123',
        'activo' => true,
    ]);

    // Asignar dos roles
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.roles.asignar', $usuario->id), [
            'rol' => Permisos::ROL_OFICINISTA,
        ])
        ->assertRedirect();

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.roles.asignar', $usuario->id), [
            'rol' => Permisos::ROL_JEFE_TALLER,
        ])
        ->assertRedirect();

    expect($usuario->fresh()->roles)->toHaveCount(2);

    // Retirar primer rol: cierra fila en historial_roles_usuario sin borrarla y aun conserva 1 rol
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.roles.retirar', $usuario->id), [
            'rol' => Permisos::ROL_OFICINISTA,
            'motivo_retiro' => 'Fin de apoyo administrativo en oficina',
        ])
        ->assertRedirect();

    $usuario->refresh();
    expect($usuario->bloqueado_en)->toBeNull()
        ->and($usuario->hasRole(Permisos::ROL_OFICINISTA))->toBeFalse()
        ->and($usuario->hasRole(Permisos::ROL_JEFE_TALLER))->toBeTrue();

    $filaCerrada = HistorialRolUsuario::query()
        ->where('usuario_id', $usuario->id)
        ->where('rol', Permisos::ROL_OFICINISTA)
        ->firstOrFail();

    expect($filaCerrada->fecha_fin)->not->toBeNull()
        ->and($filaCerrada->retirado_por)->toBe($this->admin->id)
        ->and($filaCerrada->motivo_retiro)->toBe('Fin de apoyo administrativo en oficina');

    // Retirar el ultimo rol vigente -> bloqueo automatico 'sin_roles'
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.roles.retirar', $usuario->id), [
            'rol' => Permisos::ROL_JEFE_TALLER,
            'motivo_retiro' => 'Culminación del año lectivo como jefe',
        ])
        ->assertRedirect();

    $usuario->refresh();
    expect($usuario->roles()->count())->toBe(0)
        ->and($usuario->bloqueado_en)->not->toBeNull()
        ->and($usuario->motivo_bloqueo)->toBe('sin_roles')
        ->and(HistorialRolUsuario::query()->where('usuario_id', $usuario->id)->count())->toBe(2);

    // Reasignar un rol previamente cerrado crea una nueva linea de tiempo y levanta 'sin_roles'
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.roles.asignar', $usuario->id), [
            'rol' => Permisos::ROL_OFICINISTA,
        ])
        ->assertRedirect();

    $usuario->refresh();
    expect($usuario->bloqueado_en)->toBeNull()
        ->and($usuario->motivo_bloqueo)->toBeNull()
        ->and(HistorialRolUsuario::query()->where('usuario_id', $usuario->id)->where('rol', Permisos::ROL_OFICINISTA)->count())->toBe(2);
});

it('permite al Admin actualizar credenciales sin exponer password en audit_log, bloquear/desbloquear y forzar cierre de sesion', function () {
    $ficha = Personal::create(['nombres' => 'Carmen', 'apellido_paterno' => 'Quispe', 'dni' => '46781234']);
    $usuario = Usuario::create([
        'personal_id' => $ficha->id,
        'usuario' => 'cquispe',
        'password' => 'ClaveAntigua1',
        'activo' => true,
    ]);
    $usuario->assignRole(Permisos::ROL_OFICINISTA);
    HistorialRolUsuario::create([
        'usuario_id' => $usuario->id,
        'rol' => Permisos::ROL_OFICINISTA,
        'fecha_inicio' => now(),
        'asignado_por' => $this->admin->id,
    ]);

    // Actualizar usuario y contrasena
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->put(route('administracion.usuarios.credenciales', $usuario->id), [
            'usuario' => 'cquispe2026',
            'password' => 'NuevaClaveSegura8',
            'cerrar_sesiones' => true,
            'motivo' => 'Entrega de nuevas credenciales',
        ])
        ->assertRedirect();

    $usuario->refresh();
    expect($usuario->usuario)->toBe('cquispe2026')
        ->and(Hash::check('NuevaClaveSegura8', $usuario->password))->toBeTrue()
        ->and($usuario->cierre_forzado_en)->not->toBeNull();

    // Ningun registro de audit_log expone el hash ni el texto plano de la clave
    $auditorias = DB::table('audit_log')->where('tabla', 'usuarios')->where('registro_id', (string) $usuario->id)->get();
    foreach ($auditorias as $fila) {
        expect((string) $fila->despues)->not->toContain('NuevaClaveSegura8')
            ->and((string) $fila->despues)->not->toContain('"password"');
    }

    // Bloqueo manual e intento de desbloqueo
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.bloquear', $usuario->id), [
            'observacion' => 'Licencia sin goce',
        ])
        ->assertRedirect();

    expect($usuario->fresh()->motivo_bloqueo)->toBe('manual');

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.desbloquear', $usuario->id), [
            'observacion' => 'Retorno de licencia',
        ])
        ->assertRedirect();

    expect($usuario->fresh()->bloqueado_en)->toBeNull();

    // Boton de forzar cierre de sesion
    $this->travel(2)->seconds();
    $antesCorte = $usuario->fresh()->cierre_forzado_en;

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.forzar-cierre', $usuario->id))
        ->assertRedirect();

    expect($usuario->fresh()->cierre_forzado_en->gt($antesCorte))->toBeTrue();
});

it('permite desbloquear una cuenta aunque su ficha antigua de Personal este inactiva y deniega acceso cuando rol_activo no es administrador', function () {
    $ficha = Personal::create([
        'nombres' => 'Alberto',
        'apellido_paterno' => 'Rios',
        'activo' => false,
        'fecha_cese' => '2026-05-10',
    ]);

    $usuario = Usuario::create([
        'personal_id' => $ficha->id,
        'nombre_encargado' => 'Alberto Rios',
        'usuario' => 'arios',
        'password' => 'secreto123',
        'activo' => true,
        'bloqueado_en' => now(),
        'motivo_bloqueo' => 'manual',
    ]);
    $usuario->assignRole(Permisos::ROL_OFICINISTA);

    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_ADMIN])
        ->post(route('administracion.usuarios.desbloquear', $usuario->id))
        ->assertSessionHasNoErrors();

    expect($usuario->fresh()->bloqueado_en)->toBeNull();

    // El mismo usuario admin operando con rol_activo = subdirectora_talleres recibe 403 en Administracion
    $this->actingAs($this->admin)
        ->withSession(['rol_activo' => Permisos::ROL_SUBDIRECTORA])
        ->get(route('administracion.index'))
        ->assertForbidden();
});

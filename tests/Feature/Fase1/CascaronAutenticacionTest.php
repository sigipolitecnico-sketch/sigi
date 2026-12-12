<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\Administracion\Models\Usuario;
use App\Modules\Administracion\Support\Permisos;
use App\Modules\GestionPersonal\Models\Personal;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->seed(DatabaseSeeder::class);
});

it('redirige invitados al login y no expone registro, recuperacion ni cambio de clave propia', function () {
    $this->get('/')->assertRedirect(route('login'));
    $this->get('/panel')->assertRedirect(route('login'));
    $this->get('/login')->assertOk()->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));

    $this->get('/register')->assertNotFound();
    $this->get('/forgot-password')->assertNotFound();
    $this->get('/settings/password')->assertNotFound();
});

it('autentica credenciales validas, inicializa rol_activo y anio activo y registra auditoria', function () {
    $anioActivo = AnioEscolar::query()->where('estado', 'activo')->firstOrFail();

    $respuesta = $this->post('/login', [
        'usuario' => 'admin',
        'password' => 'admin',
    ]);

    $respuesta->assertRedirect(route('administracion.index'));
    $this->assertAuthenticated();
    expect(session('rol_activo'))->toBe(Permisos::ROL_ADMIN)
        ->and(session('anio_escolar_id'))->toBe($anioActivo->id)
        ->and(DB::table('audit_log')->where('accion', 'login')->where('tabla', 'usuarios')->exists())->toBeTrue();
});

it('rechaza login con contrasena incorrecta', function () {
    $this->from('/login')
        ->post('/login', ['usuario' => 'admin', 'password' => 'clave-erronea'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('usuario');

    $this->assertGuest();
});

it('rechaza login de usuario bloqueado, inactivo o sin roles asignados', function () {
    $persona = Personal::create(['nombres' => 'Carlos', 'apellido_paterno' => 'Ramos']);
    $usuario = Usuario::create([
        'personal_id' => $persona->id,
        'usuario' => '45678912',
        'password' => 'secreto123',
        'activo' => true,
        'bloqueado_en' => now(),
        'motivo_bloqueo' => 'manual',
    ]);
    $usuario->assignRole(Permisos::ROL_OFICINISTA);

    $this->from('/login')
        ->post('/login', ['usuario' => '45678912', 'password' => 'secreto123'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('usuario');
    $this->assertGuest();

    // Desbloqueado pero inactivo
    $usuario->update(['bloqueado_en' => null, 'motivo_bloqueo' => null, 'activo' => false]);
    $this->from('/login')
        ->post('/login', ['usuario' => '45678912', 'password' => 'secreto123'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('usuario');
    $this->assertGuest();

    // Activo pero con 0 roles vigentes
    $usuario->update(['activo' => true]);
    $usuario->syncRoles([]);
    $this->from('/login')
        ->post('/login', ['usuario' => '45678912', 'password' => 'secreto123'])
        ->assertRedirect('/login')
        ->assertSessionHasErrors('usuario');
    $this->assertGuest();
});

it('expulsa en caliente a una sesion iniciada si el usuario pasa a bloqueado', function () {
    $this->post('/login', ['usuario' => 'admin', 'password' => 'admin']);
    $this->get('/administracion')->assertOk();

    $admin = Usuario::where('usuario', 'admin')->firstOrFail();
    $admin->update([
        'bloqueado_en' => now(),
        'motivo_bloqueo' => 'manual',
    ]);

    $this->get('/administracion')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('usuario');

    $this->assertGuest();
});

it('invalida sesiones anteriores a cierre_forzado_en y permite volver a ingresar despues', function () {
    $this->post('/login', ['usuario' => 'admin', 'password' => 'admin']);
    $this->get('/administracion')->assertOk();

    $admin = Usuario::where('usuario', 'admin')->firstOrFail();
    $admin->update(['cierre_forzado_en' => now()->addSecond()]);

    // La sesion previa queda invalidada de inmediato
    $this->get('/administracion')
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('usuario');
    $this->assertGuest();

    // Un nuevo login posterior a esa marca funciona normalmente
    $this->travel(2)->seconds();
    $this->post('/login', ['usuario' => 'admin', 'password' => 'admin'])
        ->assertRedirect(route('administracion.index'));
    $this->get('/administracion')->assertOk();
});

it('cambia rol_activo sin cerrar sesion actualizando permisos efectivos y modulos accesibles', function () {
    $this->post('/login', ['usuario' => 'admin', 'password' => 'admin']);

    // Como administrador ve Administracion, pero NO Personal (es de la Oficinista) ni Oficina
    $this->get('/administracion')->assertOk();
    $this->get('/personal')->assertForbidden();
    $this->get('/oficina')->assertForbidden();

    // Cambia en caliente a Oficinista sin cerrar sesion
    $this->post('/sesion/rol-activo', ['rol' => Permisos::ROL_OFICINISTA])
        ->assertRedirect(route('oficina.index'));

    expect(session('rol_activo'))->toBe(Permisos::ROL_OFICINISTA);
    $this->assertAuthenticated();

    $this->get('/oficina')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.rol_activo', Permisos::ROL_OFICINISTA)
            ->where('auth.permisos', Permisos::MATRIZ[Permisos::ROL_OFICINISTA])
        );
    $this->get('/administracion')->assertForbidden();
    $this->get('/personal')->assertOk();

    // Cambia en caliente a Subdirectora de Talleres
    $this->post('/sesion/rol-activo', ['rol' => Permisos::ROL_SUBDIRECTORA])
        ->assertRedirect(route('talleres.index'));
    $this->get('/talleres')->assertOk();
    $this->get('/oficina')->assertForbidden();

    // Bienes Patrimoniales ya no forma parte de SIGI
    $this->get('/bienes')->assertNotFound();
    $this->post('/sesion/rol-activo', ['rol' => 'auxiliar_bienes'])->assertSessionHasErrors();
});

it('impide seleccionar un rol_activo que el usuario no tiene asignado y comparte 1 solo rol para texto fijo', function () {
    $persona = Personal::create(['nombres' => 'Lucia', 'apellido_paterno' => 'Paredes']);
    $oficinista = Usuario::create([
        'personal_id' => $persona->id,
        'usuario' => 'oficinista1',
        'password' => 'clave123',
        'activo' => true,
    ]);
    $oficinista->assignRole(Permisos::ROL_OFICINISTA);

    $this->post('/login', ['usuario' => 'oficinista1', 'password' => 'clave123'])
        ->assertRedirect(route('oficina.index'));

    $this->get('/oficina')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('auth.roles_disponibles', 1)
            ->where('auth.rol_activo', Permisos::ROL_OFICINISTA)
        );

    $this->from('/oficina')
        ->post('/sesion/rol-activo', ['rol' => Permisos::ROL_ADMIN])
        ->assertRedirect('/oficina')
        ->assertSessionHasErrors('rol');

    expect(session('rol_activo'))->toBe(Permisos::ROL_OFICINISTA);
});

it('permite cambiar el anio escolar en sesion e informa si esta cerrado', function () {
    $anioCerrado = AnioEscolar::create([
        'anio' => 2025,
        'estado' => 'cerrado',
        'fecha_apertura' => '2025-03-01',
        'fecha_cierre' => '2025-12-20',
    ]);

    $this->post('/login', ['usuario' => 'admin', 'password' => 'admin']);

    $this->from('/administracion')
        ->post('/sesion/anio-escolar', ['anio_escolar_id' => $anioCerrado->id])
        ->assertRedirect('/administracion');

    expect(session('anio_escolar_id'))->toBe($anioCerrado->id);

    $this->get('/administracion')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('contexto.anio_actual.anio', 2025)
            ->where('contexto.anio_cerrado', true)
        );
});

it('ya no muestra el Panel Institucional de permisos: /panel lleva directo al modulo del rol activo', function () {
    $this->post('/login', ['usuario' => 'admin', 'password' => 'admin']);

    $this->get('/panel')->assertRedirect(route('administracion.index'));

    $this->post('/sesion/rol-activo', ['rol' => Permisos::ROL_OFICINISTA]);
    $this->get('/panel')->assertRedirect(route('oficina.index'));

    expect(file_exists(resource_path('js/pages/Panel/Index.tsx')))->toBeFalse();
});

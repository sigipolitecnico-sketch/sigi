<?php

use App\Modules\Administracion\Models\AnioEscolar;
use App\Modules\GestionPersonal\Models\Personal;
use App\Modules\Shared\Exceptions\BorradoFisicoProhibido;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->persona = Personal::create(['nombres' => 'Ana', 'apellido_paterno' => 'Prueba']);
});

it('bloquea delete() en el modelo', function () {
    expect(fn () => $this->persona->delete())->toThrow(BorradoFisicoProhibido::class);
});

it('bloquea forceDelete() en el modelo', function () {
    expect(fn () => $this->persona->forceDelete())->toThrow(BorradoFisicoProhibido::class);
});

it('bloquea destroy() y delete por query builder', function () {
    expect(fn () => Personal::destroy($this->persona->id))->toThrow(BorradoFisicoProhibido::class);
    expect(fn () => Personal::query()->where('id', $this->persona->id)->delete())->toThrow(BorradoFisicoProhibido::class);
});

it('bloquea DELETE directo a nivel de base de datos por trigger', function () {
    expect(fn () => DB::table('personal')->where('id', $this->persona->id)->delete())->toThrow(QueryException::class);
});

it('bloquea TRUNCATE a nivel de base de datos por trigger', function () {
    expect(fn () => DB::statement('TRUNCATE personal CASCADE'))->toThrow(QueryException::class);
});

it('audit_log bloquea UPDATE por trigger de solo agregar', function () {
    $id = DB::table('audit_log')->insertGetId(['accion' => 'crear', 'tabla' => 'personal']);
    expect(fn () => DB::table('audit_log')->where('id', $id)->update(['accion' => 'x']))->toThrow(QueryException::class);
});

it('audit_log bloquea DELETE por trigger de solo agregar', function () {
    $id = DB::table('audit_log')->insertGetId(['accion' => 'crear', 'tabla' => 'personal']);
    expect(fn () => DB::table('audit_log')->where('id', $id)->delete())->toThrow(QueryException::class);
});

it('solo permite un anio escolar activo', function () {
    AnioEscolar::create(['anio' => 2026, 'estado' => 'activo']);
    expect(fn () => AnioEscolar::create(['anio' => 2027, 'estado' => 'activo']))->toThrow(QueryException::class);
});

it('registra auditoria al crear', function () {
    expect(DB::table('audit_log')->where('tabla', 'personal')->where('accion', 'crear')->exists())->toBeTrue();
});

it('ya no tiene tablas de Bienes Patrimoniales: ahora es un sistema aparte', function () {
    foreach (['bienes', 'ubicaciones', 'bienes_historial', 'sesiones_inventario', 'sesion_inventario_items'] as $tabla) {
        expect(Schema::hasTable($tabla))->toBeFalse("No debe existir la tabla {$tabla}");
    }
});

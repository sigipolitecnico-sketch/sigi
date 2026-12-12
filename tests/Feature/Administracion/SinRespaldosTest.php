<?php

use App\Modules\Administracion\Support\Permisos;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

it('SIGI ya no tiene respaldos: sin panel, sin permisos, sin comandos, sin tarea programada y sin tabla vacia', function () {
    expect(Route::has('administracion.respaldos.index'))->toBeFalse()
        ->and(Route::has('administracion.respaldos.descargar'))->toBeFalse()
        ->and(collect(Permisos::MATRIZ)->flatten()->filter(fn ($p) => str_contains($p, 'respaldo'))->all())->toBe([])
        ->and(array_key_exists('sigi:respaldo-automatico', Artisan::all()))->toBeFalse()
        ->and(array_key_exists('sigi:reiniciar-carga-inicial', Artisan::all()))->toBeFalse()
        ->and(Schema::hasTable('respaldos_bd'))->toBeFalse()
        ->and(config('services.google_drive.backups_folder_id'))->toBeNull();

    Artisan::call('schedule:list');
    expect(Artisan::output())->not->toContain('respaldo');
});

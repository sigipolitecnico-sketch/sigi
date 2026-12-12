<?php

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('los comandos de app/Console/Commands solo usan Contracts de los modulos (excepcion escrita: sigi:demo)', function () {
    $prohibido = '/^use App\\\\Modules\\\\[A-Za-z]+\\\\(Models|Services|Imports|Exports|Database|Jobs|Support)\\\\/m';

    foreach (glob(app_path('Console/Commands/*.php')) as $archivo) {
        if (basename($archivo) === 'DemoCommand.php') {
            continue;
        }
        $codigo = (string) file_get_contents($archivo);
        expect(preg_match($prohibido, $codigo))->toBe(0, basename($archivo).' importa clases internas de un modulo');
        expect(str_contains($codigo, "DB::table('pagos_estudiante')") || str_contains($codigo, "DB::table('respaldos_bd')"))
            ->toBeFalse(basename($archivo).' consulta tablas de modulos');
    }
});

it('sigi:demo se niega a ejecutarse en produccion', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('sigi:demo')
        ->expectsOutputToContain('nunca en producción')
        ->assertFailed();
});

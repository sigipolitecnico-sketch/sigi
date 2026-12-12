<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Revisión rápida del estado de SIGI: base de datos, migraciones, cola, conexión real con
 * Google Drive y espacio en disco.
 *
 * Es de solo lectura: no modifica nada. Devuelve código 1 si encuentra algún problema,
 * para poder usarlo en scripts o en el cron.
 */
final class DiagnosticoCommand extends Command
{
    protected $signature = 'sigi:diagnostico';

    protected $description = 'Revisa el estado del sistema (BD, migraciones, cola, Drive, disco) sin modificar nada';

    private int $problemas = 0;

    public function handle(): int
    {
        $this->line('');
        $this->line('<options=bold>Diagnóstico de SIGI</> · '.now()->format('d/m/Y H:i'));
        $this->line(str_repeat('─', 60));

        // 1. Base de datos
        try {
            $version = (string) DB::selectOne('select version() as v')->v;
            $this->ok('Base de datos', 'conectada · '.strtok($version, ','));
        } catch (Throwable $e) {
            $this->mal('Base de datos', 'sin conexión: '.$e->getMessage());

            return self::FAILURE;
        }

        // 2. Migraciones pendientes
        Artisan::call('migrate:status', ['--pending' => true]);
        $pendientes = substr_count(Artisan::output(), 'Pending');
        $pendientes === 0
            ? $this->ok('Migraciones', 'todas aplicadas')
            : $this->mal('Migraciones', "{$pendientes} pendiente(s) · ejecute: php artisan migrate --force");

        // 3. Cola de trabajos
        $enCola = Schema::hasTable('jobs') ? DB::table('jobs')->count() : 0;
        $atascados = Schema::hasTable('jobs')
            ? DB::table('jobs')->where('created_at', '<', now()->subMinutes(30)->getTimestamp())->count()
            : 0;
        $fallidos = Schema::hasTable('failed_jobs') ? DB::table('failed_jobs')->count() : 0;
        $atascados > 0
            ? $this->mal('Cola', "{$atascados} trabajo(s) esperando más de 30 min · ¿está activo sigi-queue?")
            : $this->ok('Cola', "{$enCola} en espera · {$fallidos} fallido(s)");

        // 4. Configuración de Google Drive
        $drive = config('services.google_drive', []);
        $configurado = ! empty($drive['client_id'] ?? null) && ! empty($drive['refresh_token'] ?? null);
        if (! $configurado) {
            $this->aviso('Google Drive', 'sin credenciales · los vouchers quedan solo en el servidor');
        } else {
            // Conexión real: pide un permiso de acceso a Google y consulta la cuenta (no sube ni borra nada)
            try {
                $token = Http::asForm()->timeout(20)->post('https://oauth2.googleapis.com/token', [
                    'client_id' => $drive['client_id'],
                    'client_secret' => $drive['client_secret'] ?? '',
                    'refresh_token' => $drive['refresh_token'],
                    'grant_type' => 'refresh_token',
                ]);
                if (! $token->ok()) {
                    $this->mal('Google Drive', 'Google rechazó las credenciales ('.($token->json('error') ?? $token->status()).') · hay que generar un nuevo refresh token');
                } else {
                    $cuenta = Http::withToken((string) $token->json('access_token'))->timeout(20)
                        ->get('https://www.googleapis.com/drive/v3/about', ['fields' => 'user(emailAddress)'])
                        ->json('user.emailAddress');
                    $this->ok('Google Drive', 'conectado · cuenta '.($cuenta ?? 'desconocida'));
                }
            } catch (Throwable $e) {
                $this->mal('Google Drive', 'sin conexión a Google (¿hay internet en el servidor?): '.$e->getMessage());
            }
        }

        // 5. Espacio en disco
        $libre = @disk_free_space(storage_path());
        if ($libre !== false) {
            $gb = round($libre / 1024 ** 3, 1);
            $gb < 2 ? $this->mal('Disco', "solo {$gb} GB libres") : $this->ok('Disco', "{$gb} GB libres");
        }

        // 6. Modo de la aplicación
        $debug = (bool) config('app.debug');
        app()->environment('production') && $debug
            ? $this->mal('Aplicación', 'APP_DEBUG=true en producción · desactívelo en .env')
            : $this->ok('Aplicación', 'entorno '.app()->environment().($debug ? ' · depuración activa' : ''));

        $this->line(str_repeat('─', 60));
        $this->problemas === 0
            ? $this->info('Todo en orden.')
            : $this->error("Se encontraron {$this->problemas} problema(s).");

        return $this->problemas === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function ok(string $area, string $detalle): void
    {
        $this->line('  <fg=green>✔</> '.mb_str_pad($area, 18).' '.$detalle);
    }

    private function aviso(string $area, string $detalle): void
    {
        $this->line('  <fg=yellow>!</> '.mb_str_pad($area, 18).' '.$detalle);
    }

    private function mal(string $area, string $detalle): void
    {
        $this->problemas++;
        $this->line('  <fg=red>✘</> '.mb_str_pad($area, 18).' '.$detalle);
    }
}

<?php

namespace App\Modules\Shared\Providers;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Gate;

final class SharedServiceProvider extends ModuloServiceProvider
{
    protected function rutaBase(): string
    {
        return dirname(__DIR__);
    }

    public function boot(): void
    {
        parent::boot();

        // Ignora celdas vacías al abrir hojas Excel/CSV para evitar inflar RAM con estilos fantasma.
        Config::set('excel.imports.read_only', true);
        Config::set('excel.imports.ignore_empty', true);

        $this->asegurarMemoriaMinima(256);

        // $table->auditoria(): creado_por, actualizado_por, created_at, updated_at
        Blueprint::macro('auditoria', function () {
            /** @var Blueprint $this */
            $this->foreignId('creado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $this->foreignId('actualizado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $this->timestamps();
        });

        // $table->anulacion(): anulado_por, anulado_en, motivo_anulacion
        Blueprint::macro('anulacion', function () {
            /** @var Blueprint $this */
            $this->foreignId('anulado_por')->nullable()->constrained('usuarios')->restrictOnDelete();
            $this->timestamp('anulado_en')->nullable();
            $this->text('motivo_anulacion')->nullable();
        });

        // Policy/Gate central anio.editable reutilizable desde controladores o Policies.
        Gate::define('anio.editable', function (Authorizable $usuario, ?int $anioEscolarId = null, bool $esRegularizacionCerrado = false): bool {
            $servicio = app(AnioEscolarService::class);
            $id = $anioEscolarId ?? (int) session('anio_escolar_id', 0);
            if ($id <= 0) {
                $id = (int) ($servicio->anioActivo()['id'] ?? 0);
            }

            if ($id > 0 && $servicio->estaCerrado($id)) {
                return $esRegularizacionCerrado && $usuario->can('talleres.pagos.regularizar_cerrado');
            }

            return true;
        });
    }

    private function asegurarMemoriaMinima(int $minimoMegabytes): void
    {
        $actual = trim((string) ini_get('memory_limit'));
        if ($actual === '' || $actual === '-1') {
            return;
        }

        $unidad = strtolower(substr($actual, -1));
        $numero = (int) $actual;
        $bytesActuales = match ($unidad) {
            'g' => $numero * 1024 * 1024 * 1024,
            'm' => $numero * 1024 * 1024,
            'k' => $numero * 1024,
            default => $numero,
        };

        if ($bytesActuales > 0 && $bytesActuales < ($minimoMegabytes * 1024 * 1024)) {
            @ini_set('memory_limit', "{$minimoMegabytes}M");
        }
    }
}

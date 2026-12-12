<?php

namespace App\Modules\Shared\Concerns;

use App\Modules\Shared\Eloquent\BuilderSinBorrado;
use App\Modules\Shared\Exceptions\BorradoFisicoProhibido;
use App\Modules\Shared\Services\AuditoriaService;
use Illuminate\Support\Facades\Auth;

/**
 * Capas de proteccion a nivel de modelo (REGLAS.md, seccion 3):
 *  - delete() / forceDelete() / destroy() lanzan excepcion.
 *  - Modelo::query()->delete() lanza excepcion (BuilderSinBorrado).
 *  - Completa creado_por / actualizado_por y escribe audit_log.
 * Un modelo puede sobreescribir usaAutoria() y registraAuditoria() para
 * desactivar esos dos comportamientos (tablas sin esas columnas o ya historicas).
 */
trait RegistroProtegido
{
    protected static function bootRegistroProtegido(): void
    {
        static::deleting(function ($modelo) {
            throw BorradoFisicoProhibido::para($modelo::class);
        });

        static::creating(function ($modelo) {
            if ($modelo->usaAutoria() && Auth::id()) {
                $modelo->creado_por ??= Auth::id();
                $modelo->actualizado_por = Auth::id();
            }
        });

        static::updating(function ($modelo) {
            if ($modelo->usaAutoria() && Auth::id()) {
                $modelo->actualizado_por = Auth::id();
            }
        });

        static::created(function ($modelo) {
            if ($modelo->registraAuditoria()) {
                AuditoriaService::registrar('crear', $modelo, null, $modelo->getAttributes());
            }
        });

        static::updated(function ($modelo) {
            if ($modelo->registraAuditoria()) {
                $despues = $modelo->getChanges();
                $antes = array_intersect_key($modelo->getRawOriginal(), $despues);
                AuditoriaService::registrar('editar', $modelo, $antes, $despues);
            }
        });
    }

    protected function usaAutoria(): bool
    {
        return true;
    }

    protected function registraAuditoria(): bool
    {
        return true;
    }

    public function delete()
    {
        throw BorradoFisicoProhibido::para(static::class);
    }

    public function forceDelete()
    {
        throw BorradoFisicoProhibido::para(static::class);
    }

    public function newEloquentBuilder($query)
    {
        return new BuilderSinBorrado($query);
    }
}

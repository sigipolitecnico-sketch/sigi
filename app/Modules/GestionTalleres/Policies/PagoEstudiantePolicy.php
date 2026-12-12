<?php

namespace App\Modules\GestionTalleres\Policies;

use App\Modules\Administracion\Contracts\AnioEscolarService;
use App\Modules\GestionTalleres\Models\PagoEstudiante;
use App\Modules\GestionTalleres\Services\AccesoTalleresService;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;

final class PagoEstudiantePolicy
{
    public function __construct(
        private readonly AccesoTalleresService $accesoTalleres,
        private readonly AnioEscolarService $anioEscolarService,
    ) {}

    public function verEvidencia(Authorizable&Authenticatable $usuario, PagoEstudiante $pago): bool
    {
        if ($pago->es_pago_anio_anterior) {
            if ($usuario->can('talleres.ver_todos') || $usuario->can('talleres.ficha_deudas')) {
                return true;
            }
            if ($pago->taller_correspondiente_id !== null && $pago->anio_recaudacion_id !== null) {
                return $this->accesoTalleres->puedeAccederATaller(
                    $usuario,
                    (int) $pago->taller_correspondiente_id,
                    (int) $pago->anio_recaudacion_id,
                );
            }

            return false;
        }

        $inscripcion = $pago->inscripcion;
        if ($inscripcion === null || $inscripcion->taller_id === null) {
            return false;
        }

        return $this->accesoTalleres->puedeAccederATaller(
            $usuario,
            (int) $inscripcion->taller_id,
            (int) $inscripcion->anio_escolar_id,
        );
    }

    public function registrar(Authorizable&Authenticatable $usuario, PagoEstudiante $pago): bool
    {
        $inscripcion = $pago->inscripcion;
        if ($inscripcion === null) {
            return false;
        }

        $anioId = (int) $inscripcion->anio_escolar_id;
        $tallerId = (int) $inscripcion->taller_id;

        if (! $this->accesoTalleres->puedeAccederATaller($usuario, $tallerId, $anioId)) {
            return false;
        }

        if ($this->anioEscolarService->estaCerrado($anioId)) {
            // Unica excepcion en anio cerrado: SOLO Subdirectora sobre conceptos que seguian en deuda o parcial
            return in_array($pago->estado, ['deuda', 'parcial'], true)
                && $usuario->can('talleres.pagos.regularizar_cerrado');
        }

        return $usuario->can('talleres.pagos.registrar');
    }

    public function registrarEnTaller(Authorizable&Authenticatable $usuario, int $tallerId, int $anioEscolarId): bool
    {
        if (! $this->accesoTalleres->puedeAccederATaller($usuario, $tallerId, $anioEscolarId)) {
            return false;
        }

        if ($this->anioEscolarService->estaCerrado($anioEscolarId)) {
            return $usuario->can('talleres.pagos.regularizar_cerrado');
        }

        return $usuario->can('talleres.pagos.registrar');
    }

    public function corregir(Authorizable&Authenticatable $usuario, PagoEstudiante $pago): bool
    {
        $inscripcion = $pago->inscripcion;
        if ($inscripcion === null) {
            return false;
        }

        $anioId = (int) $inscripcion->anio_escolar_id;
        $tallerId = (int) $inscripcion->taller_id;

        if (! $this->accesoTalleres->puedeAccederATaller($usuario, $tallerId, $anioId)) {
            return false;
        }

        // En anio cerrado nadie puede corregir, reemplazar ni revertir pagos existentes
        if ($this->anioEscolarService->estaCerrado($anioId)) {
            return false;
        }

        return $usuario->can('talleres.pagos.corregir');
    }

    /** Devolución de dinero: SOLO la Subdirectora (permiso talleres.pagos.devolver). */
    public function devolver(Authorizable&Authenticatable $usuario, PagoEstudiante $pago): bool
    {
        if (! $usuario->can('talleres.pagos.devolver') || ! in_array($pago->estado, ['pagado', 'parcial'], true)) {
            return false;
        }
        // Cuotas del año (por inscripción) o de años anteriores (por año de registro); el año cerrado no se toca
        $anioId = $pago->es_pago_anio_anterior
            ? (int) $pago->anio_recaudacion_id
            : (int) ($pago->inscripcion?->anio_escolar_id ?? 0);

        return $anioId > 0 && ! $this->anioEscolarService->estaCerrado($anioId);
    }
}

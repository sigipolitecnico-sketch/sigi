<?php

namespace App\Modules\Administracion\Support;

/**
 * Fuente unica de roles y permisos. Los permisos se evalúan SOLO contra el
 * rol activo de la sesion (REGLAS.md, seccion 6), no contra la union de roles.
 */
final class Permisos
{
    public const ROL_ADMIN = 'administrador';

    public const ROL_OFICINISTA = 'oficinista';

    public const ROL_SUBDIRECTORA = 'subdirectora_talleres';

    public const ROL_JEFE_TALLER = 'jefe_taller';

    public const ROLES = [
        self::ROL_ADMIN => 'Administrador del Sistema',
        self::ROL_OFICINISTA => 'Oficinista',
        self::ROL_SUBDIRECTORA => 'Subdirectora de Talleres',
        self::ROL_JEFE_TALLER => 'Jefe de Taller',
    ];

    public const MATRIZ = [
        self::ROL_ADMIN => [
            'administracion.usuarios.gestionar', 'administracion.roles.asignar',
            'administracion.credenciales.gestionar', 'administracion.sesiones.forzar_cierre',
            'administracion.anios.gestionar', 'administracion.estructura.gestionar',
            'administracion.talleres.catalogo', 'administracion.jefes.asignar',
        ],
        self::ROL_OFICINISTA => [
            'matricula.ver', 'matricula.crear', 'matricula.editar',
            'matricula.trasladar_retirar', 'matricula.importar', 'matricula.exportar',
            'derivacion.ver', 'derivacion.registrar', 'derivacion.editar',
            // Gestion de Personal la opera la Oficinista (desde dic. 2026)
            'personal.ver', 'personal.gestionar', 'personal.importar',
        ],
        self::ROL_SUBDIRECTORA => [
            'talleres.ver_todos', 'talleres.conceptos.gestionar', // SOLO ella gestiona conceptos y montos
            'talleres.pagos.registrar', 'talleres.pagos.corregir',
            'talleres.pagos.regularizar_cerrado', // SOLO ella registra pagos atrasados en anio cerrado
            'talleres.pagos.devolver', // SOLO ella registra devoluciones de dinero
            'talleres.asignar_taller', 'talleres.cambiar_taller',
            'talleres.modulo_formativo.gestionar', 'talleres.deudores.ver',
            'talleres.deudores.exportar', 'talleres.ficha_deudas', 'talleres.whatsapp',
            'talleres.nomina.exportar', // EXCLUSIVO Subdirectora: nomina de especialidad ocupacional en PDF y Excel
        ],
        self::ROL_JEFE_TALLER => [
            'talleres.ver_asignados', 'talleres.pagos.registrar', 'talleres.pagos.corregir', // sin conceptos, sin montos y sin editar en anio cerrado
        ],
    ];

    /** @return list<string> */
    public static function todosLosPermisos(): array
    {
        return array_values(array_unique(array_merge(...array_values(self::MATRIZ))));
    }
}

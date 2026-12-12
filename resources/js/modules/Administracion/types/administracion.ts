export type SeccionAdministracionClave = 'usuarios' | 'estructura' | 'talleres';

export interface PaginationLinkItem {
    url: string | null;
    label: string;
    active: boolean;
}

export interface PaginatedData<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: PaginationLinkItem[];
}

export interface RolCatalogoItem {
    codigo: string;
    nombre: string;
}

export interface HistorialRolItem {
    id: number;
    rol: string;
    rol_nombre: string;
    fecha_inicio: string | null;
    fecha_fin: string | null;
    asignado_por: string | null;
    retirado_por: string | null;
    motivo_retiro: string | null;
}

export interface UsuarioAdminItem {
    id: number;
    nombre_encargado: string;
    usuario: string;
    activo: boolean;
    bloqueado_en: string | null;
    motivo_bloqueo: 'personal_inactivo' | 'sin_roles' | 'manual' | string | null;
    ultimo_acceso_en: string | null;
    cierre_forzado_en: string | null;
    roles: RolCatalogoItem[];
    historial_roles: HistorialRolItem[];
}

export interface UsuariosMetricas {
    total: number;
    activos: number;
    bloqueados: number;
    sin_roles: number;
}

export interface UsuariosFiltros {
    buscar: string;
    estado: string;
    rol: string;
}

export interface AnioEscolarResumen {
    id: number;
    anio: number;
    estado: 'planificado' | 'activo' | 'cerrado';
    fecha_apertura: string | null;
    fecha_cierre: string | null;
    secciones_activas_count: number;
    secciones_totales_count: number;
    jefes_vigentes_count: number;
}

export interface GradoItem {
    id: number;
    numero: number;
    nombre: string;
    activo: boolean;
}

export interface SeccionItem {
    id: number;
    anio_escolar_id: number;
    grado_id: number;
    grado_numero: number;
    grado_nombre: string;
    letra: string;
    activo: boolean;
}

export interface TallerAdminItem {
    id: number;
    codigo: string;
    nombre: string;
    activo: boolean;
    asignaciones_historicas_count: number;
}

export interface AsignacionJefeItem {
    id: number;
    anio_escolar_id: number;
    taller_id: number;
    taller_codigo: string;
    taller_nombre: string;
    usuario_id: number;
    usuario_login: string;
    jefe_nombre: string;
    jefe_dni: string | null;
    fecha_inicio: string | null;
    fecha_fin: string | null;
    motivo: string | null;
}

export interface JefeElegibleItem {
    usuario_id: number;
    usuario: string;
    nombre_completo: string;
    dni: string | null;
}

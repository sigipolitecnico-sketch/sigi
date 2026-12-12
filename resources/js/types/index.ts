import { LucideIcon } from 'lucide-react';

export interface SigiUsuarioSesion {
    id: number;
    usuario: string;
    nombre_encargado: string;
}

export interface SigiRolOpcion {
    codigo: string;
    nombre: string;
}

export interface SigiAnioEscolar {
    id: number;
    anio: number;
    estado: 'planificado' | 'activo' | 'cerrado';
}

export interface SigiAuth {
    user: SigiUsuarioSesion | null;
    rol_activo: string | null;
    rol_activo_etiqueta: string | null;
    roles_disponibles: SigiRolOpcion[];
    permisos: string[];
}

export interface SigiContexto {
    anio_actual: SigiAnioEscolar | null;
    anios_escolares: SigiAnioEscolar[];
    anio_cerrado: boolean;
}

export interface SigiFlash {
    exito?: string | null;
    error?: string | null;
}

export interface SharedData {
    name: string;
    csrf_token: string;
    auth: SigiAuth;
    contexto: SigiContexto;
    flash: SigiFlash;
    [key: string]: unknown;
}

export interface BreadcrumbItem {
    title: string;
    href: string;
}

export interface NavItem {
    title: string;
    url: string;
    icon?: LucideIcon | null;
    isActive?: boolean;
}

export interface NavGroup {
    title: string;
    items: NavItem[];
}

export interface User {
    id: number;
    name: string;
    email: string;
    avatar?: string;
    email_verified_at: string | null;
    created_at: string;
    updated_at: string;
    [key: string]: unknown;
}

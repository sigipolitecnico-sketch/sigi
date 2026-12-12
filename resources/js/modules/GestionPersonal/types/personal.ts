import { SigiPaginationLink } from '@/components/sigi';

export type AreaCursoItem = {
    id?: number | null;
    nombre: string;
    horas: number;
};

export interface PersonalItem {
    id: number;
    nombres: string;
    apellido_paterno: string;
    apellido_materno: string | null;
    nombre_completo: string;
    dni: string | null;
    celular: string | null;
    especialidad: string | null;
    cargo: string | null;
    aulas_a_cargo: string | null;
    condicion_laboral: 'nombrado' | 'contratado' | null;
    total_horas: number;
    fecha_ingreso: string | null;
    activo: boolean;
    fecha_cese: string | null;
    motivo_inactivacion: string | null;
    areas_cursos: AreaCursoItem[];
}

export interface PersonalMetricas {
    total_activos: number;
    nombrados_activos: number;
    contratados_activos: number;
    sin_dni_activos: number;
    inactivos: number;
}

export interface PersonalFiltros {
    buscar: string;
    estado: 'todos' | 'activos' | 'inactivos' | string;
    condicion: 'todas' | 'nombrado' | 'contratado' | string;
}

export interface PaginatedPersonal {
    data: PersonalItem[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: SigiPaginationLink[];
}

export interface FilaPrevisualizacionPersonal {
    fila: number;
    accion: 'crear' | 'actualizar';
    personal_id: number | null;
    valido: boolean;
    errores: string[];
    incluye_areas_cursos: boolean;
    horas_calculadas: number | null;
    datos: {
        dni: string | null;
        apellido_paterno: string;
        apellido_materno: string | null;
        nombres: string;
        cargo: string | null;
        especialidad: string | null;
        condicion_laboral: 'nombrado' | 'contratado' | null;
        celular: string | null;
        aulas_a_cargo: string | null;
        fecha_ingreso: string | null;
        areas_cursos: AreaCursoItem[];
    };
}

export interface PrevisualizacionImportacionPersonal {
    lote_id: string;
    nombre_archivo: string;
    generado_en: string;
    total_filas: number;
    validas: number;
    con_errores: number;
    nuevos: number;
    actualizaciones: number;
    filas: FilaPrevisualizacionPersonal[];
}

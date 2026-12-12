import { SigiPaginationLink } from '@/components/sigi';

export type SeccionOficinaClave = 'matriculas' | 'ratificacion' | 'estudiantes' | 'derivaciones';

export interface PaginadoSigi<T> {
    data: T[];
    current_page: number;
    last_page: number;
    from: number | null;
    to: number | null;
    total: number;
    links: SigiPaginationLink[];
}

export interface AnioResumen {
    id: number;
    anio: number;
    estado: 'planificado' | 'activo' | 'cerrado' | string;
}

export interface GradoOpcion {
    id: number;
    numero: number;
    nombre: string;
}

export interface SeccionOpcion {
    id: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    letra: string;
}

export interface ApoderadoResumen {
    id: number;
    nombre_completo: string;
    apellidos: string;
    nombres: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    telefono: string | null;
}

export interface EstudianteResumen {
    id: number;
    nombre_completo: string;
    apellido_paterno: string;
    apellido_materno: string | null;
    nombres: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    direccion: string | null;
    estado: 'activo' | 'trasladado' | 'retirado' | string;
    fecha_salida?: string | null;
    motivo_salida?: string | null;
}

export interface MatriculaFila {
    id: number;
    anio_escolar_id: number;
    seccion_id: number;
    grado_id: number | null;
    grado_numero: number | null;
    grado: string;
    letra: string;
    tipo: 'nuevo' | 'ratificacion' | 'traslado' | string;
    estado: 'matriculado' | 'trasladado' | 'retirado' | 'anulada' | string;
    fecha_matricula: string | null;
    observacion: string | null;
    motivo_anulacion: string | null;
    anulado_en: string | null;
    estudiante: EstudianteResumen;
    apoderado: ApoderadoResumen | null;
}

export interface HistorialMatriculaItem {
    id: number;
    anio_escolar_id: number;
    anio: number | null;
    seccion_id: number;
    grado_id: number | null;
    grado: string;
    letra: string;
    tipo: string;
    estado: string;
    fecha_matricula: string | null;
    observacion: string | null;
    motivo_anulacion: string | null;
}

export interface FichaEstudianteCompleta extends EstudianteResumen {
    apoderado: ApoderadoResumen | null;
    matricula_anio_actual: HistorialMatriculaItem | null;
    historial_matriculas: HistorialMatriculaItem[];
}

/** Respuesta del autollenado de Nueva matrícula (ficha ya registrada en SIGI). */
export interface EstudianteAutollenado {
    id: number;
    nombre_completo: string;
    apellido_paterno: string;
    apellido_materno: string | null;
    nombres: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    direccion: string | null;
    estado: string;
    apoderado: ApoderadoResumen | null;
    ultima_matricula: {
        id: number;
        anio: number | null;
        grado: string;
        grado_numero: number | null;
        letra: string;
        estado: string;
    } | null;
    ya_matriculado_en_anio: boolean;
    matricula_actual: {
        id: number;
        grado: string;
        letra: string;
        estado: string;
    } | null;
    grado_sugerido_numero: number;
    curso_quinto: boolean;
    seccion_sugerida_id: number | null;
}

export interface RespuestaAutollenado {
    encontrado: boolean;
    error: string | null;
    estudiante: EstudianteAutollenado | null;
}

export interface FilaPrevisualizacionNomina {
    fila: number;
    accion: 'crear_y_matricular' | 'matricular_existente' | 'actualizar_ficha' | 'actualizar_y_mover_seccion';
    operacion_etiqueta?: string;
    estudiante_id: number | null;
    valido: boolean;
    errores: string[];
    seccion_anterior_id?: number | null;
    seccion_anterior_etiqueta?: string | null;
    grado_etiqueta: string;
    datos: {
        anio_escolar_id: number;
        seccion_id: number | null;
        grado_id?: number | null;
        tipo: string;
        estado_matricula?: 'matriculado' | 'trasladado' | 'retirado' | string;
        especialidad_ocupacional?: string | null;
        modulo_formativo?: string | null;
        apellido_paterno: string;
        apellido_materno: string | null;
        nombres: string;
        tipo_documento: string | null;
        numero_documento: string | null;
        codigo_siagie: string | null;
        direccion: string | null;
        apoderado_apellidos: string | null;
        apoderado_nombres: string | null;
        apoderado_tipo_documento: string | null;
        apoderado_numero_documento: string | null;
        apoderado_telefono: string | null;
    };
}

export interface PrevisualizacionImportacionNomina {
    lote_id: string;
    anio_escolar_id: number;
    nombre_archivo: string;
    generado_en: string;
    grado_detectado?: string | null;
    seccion_detectada?: string | null;
    total_filas: number;
    validas: number;
    con_errores: number;
    nuevas_matriculas: number;
    actualizaciones_ficha: number;
    reubicaciones_seccion: number;
    filas: FilaPrevisualizacionNomina[];
}

export interface DerivacionDocumentoFila {
    id: number;
    anio_escolar_id: number;
    numero: number;
    correlativo: string;
    fecha_ingreso: string | null;
    documento: string;
    interesado_modo: 'personal' | 'apoderado' | 'texto';
    interesado_personal_id: number | null;
    interesado_apoderado_id: number | null;
    interesado_texto: string | null;
    interesado_nombre: string;
    interesado_detalle: string;
    tipo_documento: string;
    asunto: string;
    destino: string | null;
    fecha_derivacion: string | null;
    observacion: string | null;
    anulada: boolean;
    anulado_en: string | null;
    motivo_anulacion: string | null;
}

export interface PersonalOpcionLookup {
    id: number;
    nombre_completo: string;
    dni: string | null;
    cargo: string | null;
    activo: boolean;
}

export interface NominaEspecialidadEstudiante {
    item: number;
    matricula_id: number;
    estudiante_id: number;
    seccion_id: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    seccion: string;
    tipo_documento: string;
    numero_documento: string;
    codigo_siagie: string;
    apellido_paterno: string;
    apellido_materno: string;
    nombres: string;
    nombre_completo: string;
    estado_raw: string;
    estado_matricula: 'DEFINITIVA' | 'TRASLADADO' | 'RETIRADO' | string;
    taller_id: number | null;
    especialidad_ocupacional: string;
    modulo_formativo: string;
}

export interface NominaEspecialidadGrupo {
    seccion_id: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    letra: string;
    estudiantes: NominaEspecialidadEstudiante[];
}

export interface NominaEspecialidadData {
    titulo: string;
    emitido_en: string;
    anio: AnioResumen;
    institucion: {
        codigo_modular: string;
        nombre: string;
        modalidad: string;
        nivel: string;
        turno: string;
    };
    filtros_etiqueta: {
        grado: string;
        seccion: string;
        taller: string | null;
        es_seccion_unica: boolean;
    };
    totales: {
        estudiantes: number;
        definitivas: number;
        trasladados_retirados: number;
        con_taller: number;
        sin_taller: number;
    };
    grupos: NominaEspecialidadGrupo[];
}

export interface AnioResumen {
    id: number;
    anio: number;
    estado: 'planificado' | 'activo' | 'cerrado';
}

export type EstadoCuentaEstudiante = 'pago' | 'pago_parcial' | 'sin_registro';

export interface RegularizacionAnioAnteriorResumen {
    anio_correspondiente: number;
    cantidad: number;
    monto: number;
}

export interface TallerResumen {
    id: number;
    codigo: string;
    nombre: string;
    activo: boolean;
    inscritos_count?: number;
    con_pago_count?: number;
    pago_completo_count?: number;
    pago_parcial_count?: number;
    sin_registro_count?: number;
    al_dia_count?: number;
    con_deuda_count?: number;
    conceptos_activos_count?: number;
    modulos_activos_count?: number;
    monto_recaudado?: number;
    recaudado_anios_anteriores?: number;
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

export interface ModuloFormativoItem {
    id: number;
    taller_id?: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    nombre: string;
    descripcion: string | null;
    activo: boolean;
    estudiantes_activos_count?: number;
}

export interface ConceptoPagoItem {
    id: number;
    nombre: string;
    monto: number;
    orden: number;
    activo: boolean;
    grado_ids?: number[];
    alcance_etiqueta?: string;
}

export interface PagoEstudianteItem {
    id: number;
    inscripcion_id?: number;
    concepto_pago_id: number;
    concepto_nombre: string;
    monto: number;
    estado: 'deuda' | 'parcial' | 'pagado' | 'transferido' | 'anulado';
    voucher_numero: string | null;
    voucher_fecha: string | null;
    monto_pagado: number | null;
    saldo_pendiente: number;
    regularizado_en_anio_cerrado: boolean;
    evidencia_drive_id: string | null;
    evidencia_nombre: string | null;
    evidencia_mime: string | null;
    evidencia_estado: 'pendiente_subida' | 'sincronizado' | 'error_subida' | null;
    tiene_evidencia: boolean;
    nota: string | null;
}

export interface CambioTallerItem {
    id: number;
    taller_origen: string;
    taller_destino: string;
    seccion_origen: string | null;
    seccion_destino: string | null;
    fecha_cambio: string | null;
    motivo: string;
    transferencia_cuota: boolean;
}

export interface InscripcionTallerFila {
    inscripcion_id: number;
    matricula_id: number;
    estudiante_id: number;
    origen: 'primera_asignacion' | 'heredado' | 'cambio';
    fecha_asignacion: string | null;
    nombre_completo: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    seccion_id: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    seccion: string;
    estado_matricula: string;
    apoderado_id: number | null;
    apoderado_nombre: string | null;
    apoderado_telefono: string | null;
    estado_cuenta?: EstadoCuentaEstudiante;
    tiene_deuda: boolean;
    tiene_parcial?: boolean;
    monto_pagado_total: number;
    monto_pendiente_total: number;
    conceptos_adeudados: string[];
    pagos: PagoEstudianteItem[];
    cambios: CambioTallerItem[];
    comunicaciones_count: number;
}

export interface EstudiantePendienteTaller {
    matricula_id: number;
    estudiante_id: number;
    nombre_completo: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    seccion_id: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    seccion: string;
    tipo_matricula: string;
    estado_matricula?: string;
    apoderado: string | null;
    apoderado_telefono: string | null;
}

export interface DeudorTallerFila {
    inscripcion_id: number;
    estudiante_id: number;
    nombre_completo: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    grado_id: number;
    grado_numero: number;
    grado: string;
    seccion_id: number;
    seccion: string;
    estado_matricula: string;
    estado_cuenta?: 'sin_registro' | 'pago_parcial';
    taller_id: number;
    taller_codigo: string;
    taller_nombre: string;
    conceptos_adeudados: {
        pago_id: number;
        concepto_id: number;
        nombre: string;
        estado: 'deuda' | 'parcial';
        monto: number;
        monto_pagado: number;
        saldo_pendiente: number;
    }[];
    conceptos_resumen: string;
    monto_pendiente: number;
    apoderado_id: number | null;
    apoderado_nombre: string | null;
    apoderado_telefono: string | null;
    comunicaciones_count: number;
}

export interface InscritoCambioItem {
    inscripcion_id: number;
    estudiante_id: number;
    nombre_completo: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    grado_id: number;
    grado_numero: number;
    grado: string;
    seccion_id: number;
    seccion: string;
    estado_matricula: string;
    estado_cuenta?: 'sin_registro' | 'pago_parcial';
    taller_id: number;
    taller_codigo: string;
    taller_nombre: string;
    tiene_deuda: boolean;
    monto_pendiente_total: number;
}

export interface CambioTallerRegistro {
    id: number;
    estudiante_id: number;
    nombre_completo: string;
    numero_documento: string | null;
    taller_origen: string;
    taller_destino: string;
    seccion_origen: string | null;
    seccion_destino: string | null;
    fecha_cambio: string | null;
    motivo: string;
    transferencia_cuota: boolean;
}

export interface FichaHistoricaData {
    estudiante: {
        id: number;
        nombre_completo: string;
        tipo_documento: string | null;
        numero_documento: string | null;
        codigo_siagie: string | null;
    };
    apoderado: {
        apoderado_id?: number;
        apoderado?: string | null;
        telefono?: string | null;
    } | null;
    totales: {
        anios_cursados: number;
        total_pagado: number;
        total_deuda: number;
        comunicaciones_registradas: number;
    };
    periodos: {
        anio: number;
        estado_anio: string;
        grado: string;
        seccion: string;
        estado_matricula: string;
        taller_codigo: string;
        taller_nombre: string;
        origen_asignacion: string;
        pagado_anio: number;
        deuda_anio: number;
        pagos: {
            id: number;
            concepto: string;
            taller_concepto: string;
            monto: number;
            estado: 'deuda' | 'parcial' | 'pagado' | 'transferido' | 'anulado';
            voucher_numero: string | null;
            voucher_fecha: string | null;
            monto_pagado: number | null;
            saldo_pendiente: number;
            regularizado_en_anio_cerrado: boolean;
            es_pago_anio_anterior?: boolean;
            anio_recaudacion?: number | null;
            grado_correspondiente?: string | null;
            cuenta_en_estadisticas?: boolean;
            anio_correspondiente?: number;
            grado_correspondiente_id?: number | null;
            taller_correspondiente_id?: number | null;
            anio_recaudacion_abierto?: boolean;
            motivo_anulacion?: string | null;
            anulado_en?: string | null;
            devoluciones?: { id: number; monto: number; fecha: string | null; motivo: string; sigue_debiendo: boolean; tiene_constancia: boolean }[];
            tiene_evidencia?: boolean;
            evidencia_estado?: string | null;
            nota?: string | null;
        }[];
        cambios: {
            fecha_cambio: string | null;
            origen: string;
            destino: string;
            motivo: string;
            transferencia_cuota: boolean;
        }[];
    }[];
    comunicaciones: {
        id: number;
        anio: number | null;
        telefono_destino: string;
        canal: string;
        asunto: string;
        mensaje: string;
        enviada_en: string | null;
    }[];
}

export interface EstudianteSalidaTaller {
    matricula_id: number;
    estudiante_id: number;
    inscripcion_id: number | null;
    nombre_completo: string;
    tipo_documento: string | null;
    numero_documento: string | null;
    codigo_siagie: string | null;
    seccion_id: number;
    grado_id: number;
    grado_numero: number;
    grado: string;
    seccion: string;
    estado_matricula: 'trasladado' | 'retirado' | 'matriculado' | string;
    fecha_salida: string | null;
    motivo_salida: string | null;
    taller_id: number | null;
    taller_codigo: string | null;
    taller_nombre: string;
}

export interface FilaPrevisualizacionImportacionTalleres {
    fila: number;
    grupo: 'nuevo' | 'cambio_taller' | 'salida' | 'sin_cambios' | 'error';
    operacion_etiqueta: string;
    valido: boolean;
    errores: string[];
    estudiante_id: number | null;
    grado_etiqueta: string;
    taller_anterior_nombre: string | null;
    taller_destino_nombre: string;
    datos: {
        anio_escolar_id: number;
        seccion_id: number | null;
        grado_id: number | null;
        apellido_paterno: string;
        apellido_materno: string | null;
        nombres: string;
        tipo_documento: string | null;
        numero_documento: string | null;
        codigo_siagie: string | null;
        estado_matricula: string;
        taller_id: number | null;
        modulo_formativo: string | null;
    };
}

export interface PrevisualizacionImportacionTalleres {
    lote_id: string;
    anio_escolar_id: number;
    nombre_archivo: string;
    generado_en: string;
    grado_detectado: string | null;
    seccion_detectada: string | null;
    total_filas: number;
    validas: number;
    con_errores: number;
    nuevas_asignaciones: number;
    cambios_taller: number;
    salidas_sincronizadas: number;
    filas: FilaPrevisualizacionImportacionTalleres[];
}

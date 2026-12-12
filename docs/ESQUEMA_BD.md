# Esquema de Base de Datos (Fase 0) — PostgreSQL 16+

Leyenda:
- Todas las claves foráneas usan `restrictOnDelete`.
- Todas las tablas de dominio bloquean `DELETE` y `TRUNCATE` por trigger (`ProtegeBorrado::en`).
- **(S)** = Tabla de solo agregar (`ProtegeBorrado::soloAgregar`: bloquea además `UPDATE`).

---

## Shared
- `audit_log` **(S)**: `usuario_id`, `rol_activo`, `accion`, `tabla`, `registro_id`, `antes` (`jsonb`), `despues` (`jsonb`), `motivo`, `ip`, `creado_en`.

## Administración (`Administracion`)
- `usuarios`: `nombre_encargado` (texto, nombre de la persona a cargo de la cuenta), `personal_id` (opcional, único si existe, FK a `personal`; **histórico**: desde dic. 2026 las cuentas nuevas no se vinculan a Personal), `usuario` (único), `password`, `activo`, `ultimo_acceso_en`, `cierre_forzado_en`, `bloqueado_en`, `motivo_bloqueo`, `remember_token`, auditoría. *(Sin cambio de contraseña propia).*
- `anios_escolares`: `anio` (único, 2000..2100), `estado` (`planificado` | `activo` | `cerrado`), `fecha_apertura`, `fecha_cierre`, auditoría. **Un solo `activo`** (índice único parcial).
- `grados`: `numero` 1 a 5 (único), `nombre` (`1ro`..`5to`), `activo`, auditoría.
- `secciones`: `anio_escolar_id`, `grado_id`, `letra` (`A`..`Z`), `activo`, auditoría. Único `(anio_escolar_id, grado_id, letra)`.
- `talleres`: `codigo` (único), `nombre`, `activo`, auditoría.
- `asignaciones_jefe_taller`: `anio_escolar_id`, `taller_id`, `usuario_id`, `fecha_inicio`, `fecha_fin`, `motivo`, auditoría. Índice único parcial `(anio_escolar_id, taller_id) WHERE fecha_fin IS NULL` (un solo Jefe vigente por taller y año).
- `historial_roles_usuario`: `usuario_id`, `rol`, `fecha_inicio`, `fecha_fin`, `asignado_por`, `retirado_por`, `motivo_retiro`, timestamps. Índice único parcial `(usuario_id, rol) WHERE fecha_fin IS NULL` (permite múltiples roles distintos vigentes por usuario, sin duplicar el mismo rol activo).
- ~~`respaldos_bd`~~: **retirada.** SIGI ya no hace respaldos; la migración `2026_12_11_000100_retirar_respaldos_bd` la elimina solo si está vacía (si tuviera filas, queda sin uso y sin código que la lea ni escriba).
- Tablas de Spatie (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`): publicadas con `vendor:publish`.

## Gestión de Personal (`GestionPersonal`)
- `personal`: `nombres`, `apellido_paterno`, `apellido_materno` (nullable), `dni` (8 dígitos, opcional, único si existe), `celular`, `especialidad`, `cargo`, `aulas_a_cargo`, `condicion_laboral` (`nombrado` | `contratado`), `total_horas`, `fecha_ingreso`, `activo`, `fecha_cese`, `motivo_inactivacion`, auditoría.
- `personal_areas_cursos`: `personal_id`, `nombre`, `horas`, `activo`, auditoría.

## Oficina y Matrícula (`OficinaMatricula`)
- `apoderados`: `apellidos`, `nombres`, `tipo_documento` (`dni` | `ce` | `pasaporte` | `otro`), `numero_documento` (8 dígitos si `dni`; alfanumérico 4..15 en otros; opcional; único si se llena), `telefono`, `activo`, auditoría.
- `estudiantes`: `apellido_paterno`, `apellido_materno` (nullable), `nombres`, `tipo_documento` y `numero_documento` (misma regla que `apoderados`), `codigo_siagie` (14 dígitos, opcional, único si se llena), `apoderado_id`, `direccion`, `estado` (`activo` | `trasladado` | `retirado`), `fecha_salida`, `motivo_salida`, auditoría.
- `matriculas`: `estudiante_id`, `anio_escolar_id`, `seccion_id`, `tipo` (`nuevo` | `ratificacion` | `traslado`; en pantallas y reportes `ratificacion` se muestra como **Continuador**), `estado` (`matriculado` | `trasladado` | `retirado` | `anulada`; desde dic. 2026 ya no se anulan matrículas: `anulada` queda solo como historial), `fecha_matricula`, `observacion`, auditoría, anulación. Índice único parcial `(estudiante_id, anio_escolar_id) WHERE estado <> 'anulada'`.
- `derivacion_documentos`: `anio_escolar_id`, `numero` (único por año), `fecha_ingreso`, `documento`, interesado (`interesado_personal_id` | `interesado_apoderado_id` | `interesado_texto`, `CHECK num_nonnulls(...) = 1`), `tipo_documento`, `asunto`, `destino`, `fecha_derivacion`, `observacion`, auditoría, anulación.

## Gestión de Talleres (`GestionTalleres`)
- `modulos_formativos`: `anio_escolar_id`, `taller_id`, `grado_id`, `nombre`, `descripcion`, `activo`, auditoría. Único `(anio_escolar_id, taller_id, grado_id)`.
- `conceptos_pago`: `anio_escolar_id`, `taller_id`, `nombre`, `monto` (`>= 0`), `orden`, `activo`, auditoría. Único `(anio_escolar_id, taller_id, nombre)`. **Solo la Subdirectora escribe aquí.**
- `inscripciones_taller`: `matricula_id` (único), `estudiante_id`, `anio_escolar_id`, `taller_id`, `origen` (`primera_asignacion` | `heredado` | `cambio`), `asignado_por`, `fecha_asignacion`, auditoría. Único `(estudiante_id, anio_escolar_id)`.
- `cambios_taller` **(S)**: `inscripcion_id`, `taller_origen_id`, `taller_destino_id` (`<> origen`), `seccion_origen_id`, `seccion_destino_id`, `fecha_cambio`, `motivo` (obligatorio no vacío), `transferencia_cuota`, `registrado_por`, `creado_en`.
- `pagos_estudiante`: `inscripcion_id`, `concepto_pago_id`, `monto` (foto al generar), `estado` (`deuda` | `pagado` | `transferido`), `voucher_numero`, `voucher_fecha` (obligatoria si `pagado`), `monto_pagado`, `regularizado_en_anio_cerrado`, `transferido_a_id`, `evidencia_drive_id`, `evidencia_nombre`, `evidencia_mime`, `evidencia_estado` (`pendiente_subida` | `sincronizado` | `error_subida`), `evidencia_temp_path`, `nota`, `cuenta_en_estadisticas` (boolean, default `true`; en pagos de años anteriores indica si suma al Total recaudado del año). Cuotas de años anteriores (`es_pago_anio_anterior = true`): `monto` = cuota de ese año, `monto_pagado` (null si la debe), `estado` `deuda` | `parcial` | `pagado` | `anulado` (con `anulado_en`, `anulado_por`, `motivo_anulacion` obligatorio; solo años anteriores), `taller_correspondiente_id` = taller de ese año, auditoría. Único `(inscripcion_id, concepto_pago_id)`.
- `devoluciones_pago` **(S, solo agregar)**: `pago_estudiante_id`, `monto` (>0), `fecha`, `motivo` (obligatorio), `sigue_debiendo` (boolean), `constancia_ubicacion` (ID de Drive o `local:ruta`), `constancia_nombre`, `constancia_mime`, `registrado_por`, `creado_en`. El pago se ajusta (`monto_pagado`, o `monto` si la cuota se cierra) y queda en `audit_log`.
- `comunicaciones_apoderado` **(S)**: `estudiante_id`, `anio_escolar_id`, `apoderado_id`, `telefono_destino`, `canal`, `asunto`, `mensaje`, `usuario_id`, `enviada_en`.

## ~~Bienes Patrimoniales~~ (retirado de SIGI)
Bienes Patrimoniales pasó a ser un sistema aparte con su propia base de datos (dic. 2026). La migración `database/migrations/2026_12_11_000200_retirar_tablas_bienes_patrimoniales` elimina `ubicaciones`, `bienes`, `bienes_historial`, `sesiones_inventario` y `sesion_inventario_items` **solo si todas están vacías**; si alguna tuviera filas, se conservan todas sin uso (ningún código de SIGI las lee ni escribe). En una instalación nueva ya no se crean.

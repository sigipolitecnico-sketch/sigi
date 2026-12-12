# Especificación Funcional Unificada — SIGI (Fase 1)
**Institución:** I.E. Politécnico Rafael Santiago Loayza Guevara  
**Estado:** Fuente funcional oficial y definitiva (reemplaza al borrador en PDF y a los parches previos).

---

## 1. Propósito, Roles y Reglas Transversales

Plataforma web de gestión institucional para una institución educativa pública técnica de nivel secundario (1.º a 5.º de secundaria, secciones configurables por año —habitualmente A hasta G—, con 10 talleres técnicos actuales).

### 1.1 Roles de la Fase 1
1. `administrador` — **Administrador del Sistema**
2. `oficinista` — **Oficinista**
3. `subdirectora_talleres` — **Subdirectora de Talleres**
4. `jefe_taller` — **Jefe de Taller**

*(El rol `auxiliar_bienes` se retiró en dic. 2026: Bienes Patrimoniales es ahora un sistema aparte.)*

### 1.2 Reglas transversales obligatorias
- **Crecimiento y relevo de practicantes:** El sistema está construido como un **Monolito Modular** preparado para sumar nuevos roles (p. ej. *Secretaría*, *Biblioteca*, *Archivo Histórico y Actas*) y módulos futuros sin rehacer tablas ni romper lo existente.
- **Múltiples roles por persona, evaluación solo por rol activo:** Una misma persona puede tener varios roles asignados al mismo tiempo, rotar de cargo o quedarse sin roles. Cuando tiene 2 o más roles vigentes, el sidebar muestra un selector de **Rol / Cargo activo** que cambia la interfaz y permisos en caliente sin cerrar sesión. **Toda verificación de permisos (`Gate` / `Policies`) se evalúa exclusivamente contra `session('rol_activo')`**, nunca contra la unión de roles. Si tiene un solo rol, se muestra como texto fijo sin desplegable.
- **Cero borrado físico (4 capas):** Ningún registro de dominio ni archivo histórico se elimina físicamente. Todo se desactiva (`activo = false`), se da de baja (`en_baja = true`), se cierra en su línea de tiempo (`fecha_fin`) o se anula/revierte dejando trazabilidad en `audit_log`.
- **Ciclo por Año Escolar:**
  - Selector de Año Escolar en el sidebar (por defecto el único año con `estado = 'activo'`; otros estados: `planificado`, `cerrado`).
  - **Módulos anuales:** Oficina y Matrícula, Gestión de Talleres, y estructura anual de Administración (secciones y asignación de Jefes de Taller).
  - **Módulo continuo:** Gestión de Personal.
  - **Candado de año cerrado:** Un año `cerrado` pasa a **modo solo lectura** en todos los módulos anuales mediante middleware/policy central (`anio.editable`).
  - **Única excepción en año cerrado:** **Únicamente la Subdirectora de Talleres** (permiso `talleres.pagos.regularizar_cerrado`) puede registrar el pago tardío y adjuntar el voucher de una deuda pendiente cuando el alumno acude a su oficina a regularizar (`regularizado_en_anio_cerrado = true` y `voucher_fecha` con la fecha real del recibo). Para los Jefes de Taller y demás roles, un año cerrado es 100 % solo lectura. En un año cerrado nadie puede revertir ni reemplazar pagos ya registrados.

---

## 2. Especificación por Módulo

### Módulo 1 (Construcción en Fase 2): Gestión de Personal (Plana Institucional)
- **Operador:** **Oficinista** (permisos `personal.ver`, `personal.gestionar`, `personal.importar`; desde dic. 2026 el Administrador ya no opera este módulo).
- **Alcance:** Directorio laboral continuo e independiente de las cuentas de acceso (un docente, directivo, auxiliar o administrativo existe aquí aunque no tenga usuario en SIGI).
- **Datos:** Nombres, apellido paterno, apellido materno (opcional), DNI de 8 dígitos (opcional si está pendiente de regularizar; único cuando se llena), celular, especialidad, cargo, aulas a cargo (texto opcional pensado para Auxiliares), condición laboral (`nombrado` | `contratado`), fecha de ingreso, áreas o cursos a cargo totalmente flexibles/editables (`personal_areas_cursos`) con sus horas asignadas, y cálculo automático de `total_horas`.
- **Inactivación sin borrado:** Marcar como inactivo registra `fecha_cese` y `motivo_inactivacion` opcional/descriptivo. *(Ya no bloquea cuentas: las cuentas de usuario no dependen de Personal.)*
- **Carga masiva:** Importar / actualizar desde Excel con vista previa y validación de errores antes de confirmar.

---

### Módulo 2 (Construcción en Fase 3): Administración y Configuración del Sistema
- **Operador:** Administrador del Sistema.
- **Usuarios, credenciales y sesiones:**
  - Crea cuentas de acceso **sin ficha de Personal**: escribe en un campo de texto el nombre del encargado, el usuario, la contraseña y los roles. Se ingresa solo con el nombre de usuario.
  - No existe autorregistro ni recuperación pública de clave, y **ningún usuario cambia su propia contraseña**. Solo el Administrador crea cuentas, asigna/cambia usuario y contraseña para entregar credenciales nuevas, bloquea/desbloquea cuentas manualmente y fuerza el cierre de sesión inmediato (`cierre_forzado_en`).
  - **Bloqueo automático:** La cuenta se bloquea (`bloqueado_en`, `motivo_bloqueo`) si se queda sin roles vigentes. Si el encargado deja el colegio, el Administrador la bloquea a mano.
  - **Historial de roles:** Al retirar un rol nunca se elimina el registro histórico; se cierra la fila vigente en `historial_roles_usuario` con `fecha_fin`, `retirado_por` y `motivo_retiro`.
- **Ciclo de Años Escolares y Estructura:**
  - Apertura de años planificados, activación del año vigente (solo uno activo a la vez) y cierre de años anteriores (dispara `AnioEscolarCerrado`).
  - Grados (1.º a 5.º de secundaria) y Secciones configurables por año y grado (letras A–G u otras letras A–Z editables, desactivables sin borrar historial).
- **Catálogo de Talleres y Asignación de Jefes:**
  - Administra el catálogo de Talleres (los 10 actuales, pudiendo crear nuevos, renombrarlos o desactivarlos sin perder historial).
  - Configura anualmente qué talleres tiene a cargo cada Jefe de Taller (`asignaciones_jefe_taller`). Si cambia a mitad de año, cierra la asignación previa con `fecha_fin` y crea la nueva.
- **Sin respaldos:** SIGI no realiza copias de seguridad de la base de datos. Si falla el disco del equipo o servidor, se pierden los datos.
- **Comando de consola:** Comando Artisan para crear el primer Administrador real en producción (en `local`/`testing` corre `UsuarioDesarrolloSeeder` con `admin`/`admin` y los 4 roles).

---

### Módulo 3 (Construcción en Fase 4): Oficina y Matrícula
- **Operador:** Oficinista.
- **Ficha única del estudiante + Matrícula anual:**
  - Llave real: `id` interno automático. Oficina es el único módulo dueño de `estudiantes` y `apoderados`.
  - **Identificación flexible (peruanos, extranjeros o pendientes):** Tanto en estudiantes como en apoderados se usa `tipo_documento` (`dni`, `ce`, `pasaporte`, `otro`) + `numero_documento` (8 dígitos exactos si es `dni`; alfanumérico de 4 a 15 caracteres en los demás). Es opcional (si se llena, van ambos campos) y único cuando se llena.
  - **Código SIAGIE:** 14 dígitos numéricos, opcional, separado del documento y único solo cuando se llena. **Prohibido autogenerarlo** (jamás `000000 + DNI`).
  - **Apoderado:** Apellidos, nombres, documento opcional y teléfono (usado por Talleres vía contrato para WhatsApp).
  - **Matrícula anual y autollenado:** Una matrícula activa por estudiante y año escolar (ignorando las antiguas anuladas). En *Nueva matrícula*, al escribir el N.º de documento (DNI, CE o pasaporte) o el código SIAGIE, si el alumno ya existe en SIGI se completan solos sus datos y los de su apoderado (sin RENIEC); la Oficinista solo elige grado y sección y puede corregir lo que haya cambiado (se actualiza la misma ficha, nunca se duplica). Si ya tiene matrícula en ese año, se avisa. Si no existe, se llena a mano. Desde 2027 servirá con todos los alumnos registrados en 2026. Dispara `EstudianteMatriculado`. *(La pantalla de Ratificación se retiró en dic. 2026; las matrículas de tipo `ratificacion` se muestran como **Continuador**.)*
  - **Cambios de estado:** La Oficinista marca estudiante/matrícula como `trasladado` o `retirado` (con fecha y motivo) sin borrar registros; el alumno pasa automáticamente a *Trasladados y Retirados* de Talleres. **No existe anulación de matrículas** (retirada dic. 2026); las matrículas `anulada` anteriores se conservan como historial.
  - **Importación y Exportación:** Importar/actualizar desde Excel compatible con nóminas SIAGIE (con vista previa y validación de errores antes de confirmar). Exportar nóminas en Excel y PDF por año, grado y sección.
- **Derivación de documentos:**
  - Correlativo `numero` único por año escolar, `fecha_ingreso`, `documento`, `interesado` (exactamente uno entre: ficha de Personal vía `PersonalLookupService`, Apoderado o texto libre), `tipo_documento`, `asunto`, `destino`, `fecha_derivacion`, `observacion`, y opción de anulación con motivo.

---

### Módulo 4 (Construcción en Fase 5): Gestión de Talleres
- **Operadores y separación estricta de permisos:**
  - **Subdirectora de Talleres:** Visualiza y supervisa todos los talleres. **Es la única que crea y edita conceptos de pago y montos por taller y año** (`talleres.conceptos.gestionar`). Gestiona los *Módulos Formativos* anuales por taller y grado; asigna taller a ingresantes de 1.º y traslados; ejecuta cambios de taller; registra y corrige pagos; regulariza pagos pendientes en años cerrados; consulta y exporta la lista global de deudores; imprime la ficha individual histórica de deudas; y envía recordatorios por WhatsApp.
  - **Jefe de Taller:** Visualiza **únicamente** los talleres que tiene asignados vigentes en ese año escolar. **No puede crear ni editar conceptos ni montos.** Registra y corrige pagos (vouchers) de sus alumnos mientras el año escolar esté activo.
- **Continuidad anual y Cambios de Taller:**
  - Al matricular a un estudiante antiguo (`EstudianteMatriculado`), hereda automáticamente el último taller cursado (`origen = 'heredado'`) y genera sus registros en `pagos_estudiante` con foto del monto de cada concepto vigente del taller. Solo ingresantes de 1.º y traslados sin historial requieren asignación manual (`primera_asignacion`).
  - **Importación de reportes SIAGIE** (pantalla *Importar Estudiantes* y comando `sigi:carga-inicial`, ambos con la misma regla): un alumno con matrícula DEFINITIVA sin taller/especialidad se acepta y queda en *Asignación inicial* para que la Subdirectora le asigne taller. Un alumno que llega marcado como TRASLADADO o RETIRADO se registra con ese estado y aparece directamente en *Trasladados y Retirados* (fuera de las listas activas de talleres, deudores y asignación).
  - **Marcar salida:** cuando la Subdirectora (o la Oficinista desde Matrículas) marca a un alumno activo como trasladado o retirado, sale de las listas activas y pasa directamente a *Trasladados y Retirados*, **conservando el taller donde estaba**. En ese apartado la Subdirectora puede corregir el taller de referencia (o ponerlo si figuraba "Sin taller registrado") y reactivar al alumno marcado por error mientras el año esté abierto. Al marcar, la Subdirectora **debe elegir** si es Trasladado o Retirado (no viene ninguno marcado por defecto).
  - **Cambio de taller:** Habitual en enero/febrero, sin candados rígidos de calendario en BD (Dirección puede autorizar excepciones). Registra en `cambios_taller` (tabla de solo agregar): taller origen → destino, sección origen → destino, fecha, `motivo` obligatorio en texto libre y `transferencia_cuota`. Si cambia de sección, invoca `CambioSeccionService` de Oficina validando que sea **dentro del mismo grado**. Si un alumno regresara en ese mismo periodo a un taller que ya tuvo ese año, se reutilizan/reactivan sus filas existentes en `pagos_estudiante` para no violar la unicidad `(inscripcion_id, concepto_pago_id)`.
- **Registro de Pagos, Modo Lote de Vouchers (PDF) y Almacenamiento en Google Drive:**
  - **Modo Lote con Vista al Costado:** Permite subir un único PDF escaneado con múltiples vouchers del taller. La interfaz divide las páginas del PDF y muestra a la izquierda la página actual en grande y a la derecha la lista/buscador de estudiantes del taller para elegir alumno/concepto, digitar `voucher_numero` y `voucher_fecha` mirando el comprobante y avanzar a la siguiente página con Enter.
  - **Modo Individual:** Permite registrar `voucher_numero` + `voucher_fecha` y adjuntar evidencia opcional (archivo suelto, cámara móvil o pegar captura `Ctrl+V` desde WhatsApp Web).
  - **Subida asíncrona a Google Drive y limpieza del VPS:** Al confirmar un pago con archivo, la página/imagen optimizada se guarda temporalmente en disco local (`evidencia_estado = 'pendiente_subida'`), un Job en segundo plano la sube a `SIGI_Evidencias/{Anio}/{CodigoTaller}/` en la cuenta dedicada de Google Drive (OAuth 2.0), guarda `evidencia_drive_id`, marca `sincronizado` y **elimina el archivo temporal del VPS**.
  - **Orden de las carpetas en Drive (para encontrar vouchers fácil):** `SIGI_Evidencias / {Año} / {Taller} / {Grado y sección}` (ej. `2027/Carpintería/1ro A/`); los pagos de años anteriores van en `{Año}/Pagos de años anteriores/` y los vouchers de pagos revertidos en `{Año}/Revertidos/`. Cada archivo se llama `APELLIDOS, NOMBRES - Concepto - S monto - dd-mm-aaaa[ - Rec número].ext`, así se ordenan como la nómina y se encuentran con el buscador de Drive. Si ya existe uno con el mismo nombre se agrega ` (2)`, ` (3)`… La carpeta del taller se reconoce por su ID: si se renombra el taller, se renombra la carpeta (no se duplica).
  - **Salvavidas ante errores humanos (solo en año escolar ACTIVO):**
    1. *En pleno Modo Lote:* controles para **Volver a la página anterior / Deshacer asignación**, **Rotar 90°**, **Saltar página en blanco** y **Reutilizar la misma página** para otro concepto/alumno antes de avanzar.
    2. *Corrección posterior de datos o archivo:* permite corregir N.º/fecha o reemplazar el voucher exigiendo `motivo` obligatorio en auditoría. El archivo previo en Google Drive **jamás se elimina**; su ID anterior queda preservado en `audit_log`.
    3. *Reversión por alumno equivocado:* permite revertir un pago de `pagado` a `deuda` exigiendo `motivo` obligatorio en `audit_log`. El voucher se quita del pago y se guarda aparte en la carpeta **Revertidos** (en Google Drive o en el servidor); no se borra.
    4. *Cuotas de años anteriores (solo Subdirectora):* son **individuales por alumno**, con el **taller y grado de ese año** (un alumno pudo estar en otro taller). Se registran desde el historial del alumno indicando el monto de la cuota y lo pagado: si lo pagado es 0 queda como **deuda de año anterior** (sin fecha ni voucher), si es menor queda **parcial**; ambas aparecen en **Deudores** (en la fila de su taller actual, con el nombre del taller de ese año) hasta que la Subdirectora edite lo pagado. Nunca se crean conceptos generales del año actual para cuotas de años anteriores. Se pueden **editar** después (monto de la cuota, lo pagado, fecha, recibo, concepto, año, grado, taller, nota y voucher) y, si se registraron por error, **anular** con motivo obligatorio (estado `anulado`: no se borra, queda en el historial con motivo, fecha y usuario, sale de Deudores y de la recaudación, y ya no se edita). Al registrar o editar, la Subdirectora **debe elegir** (no viene marcado) si el pago **cuenta en las estadísticas** del año: si sí, suma al Total recaudado; si no, solo queda en el historial del alumno.
    5. *Devolución de dinero (solo Subdirectora, año abierto):* desde el historial del alumno, botón **Devolución** en una cuota pagada o parcial, del año o de años anteriores (en estas, con el año de registro abierto). Pide monto (hasta lo pagado), fecha, **motivo obligatorio**, constancia opcional (Drive `SIGI_Evidencias/{Año}/Devoluciones/` o el servidor) y la decisión obligatoria, sin opción marcada, de si **el alumno sigue debiendo** la cuota: *sí* → lo devuelto vuelve a quedar pendiente; *no* → la cuota queda cerrada con lo que quedó pagado. El pago no se borra: la devolución se guarda en `devoluciones_pago` (solo agregar), aparece como línea aparte en el historial y en `audit_log` (`registrar_devolucion_pago`); lo devuelto deja de contar en el Total recaudado. Es distinto de *Revertir* (que es para pagos registrados por error).
    6. *En año escolar CERRADO:* prohibido revertir o reemplazar pagos existentes; solo la Subdirectora puede registrar pagos de conceptos que seguían en `deuda`.
- **Reportes y Comunicaciones:**
  - **Lista global de deudores por año:** Filtrable por año, taller, grado y sección; exportable a Excel y PDF. Muestra alumno, grado/sección, taller, conceptos adeudados y monto pendiente.
  - **Ficha individual de deudas (PDF / Impresión):** Documento consolidado del estudiante con sus datos y el historial completo de talleres, pagos y deudas de todos los años cursados.
  - **WhatsApp y llamadas de atención:** Desde el perfil del estudiante abre `wa.me/51...` al teléfono del apoderado con asunto y mensaje prellenados y editables. Al confirmar, inserta en `comunicaciones_apoderado` (solo agregar) incrementando el contador histórico de intentos de comunicación.

---

### ~~Módulo 5: Bienes Patrimoniales~~ — separado de SIGI
- Desde diciembre de 2026 Bienes Patrimoniales es un **sistema aparte** (proyecto `bienes-patrimoniales`): se instala solo en la PC de la persona encargada (Windows), no tiene login y su inventario es acumulativo, sin año escolar. Su especificación vive en ese proyecto.
- En SIGI ya no existen el módulo, el rol `auxiliar_bienes`, la *Supervisión de Bienes* del Jefe de Taller ni el vínculo de talleres con ambientes de bienes.

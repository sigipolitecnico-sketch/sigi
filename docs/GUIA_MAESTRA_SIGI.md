# Guía Maestra del Proyecto SIGI — El Qué y el Porqué de Todo
**Institución:** I.E. Politécnico Rafael Santiago Loayza Guevara  
**Propósito de este documento:** Que puedas leer en un solo lugar, sin enredos ni tecnicismos oscuros, **absolutamente todo lo que hará tu sistema y por qué se tomó cada decisión**, para que des tu visto bueno general con 100 % de tranquilidad antes de que el agente escriba una sola línea de código.

> [!IMPORTANT]
> **Nada de tu idea original se ha recortado ni deformado.** Todos los ajustes incluidos aquí sirven únicamente para blindar lo que ya definiste, eliminar las partes confusas del borrador en PDF y evitar que el agente cometa errores al programar.

---

## 1. Visión General: ¿Qué estamos construyendo y por qué así?

**SIGI** es la plataforma web institucional del colegio (1.º a 5.º de secundaria, secciones configurables de la A a la G, con 10 talleres técnicos actuales). En esta **Fase 1** digitaliza el trabajo diario de **4 cargos reales**:
1. **Administrador del Sistema**
2. **Oficinista**
3. **Subdirectora de Talleres**
4. **Jefe de Taller** (actualmente 3 personas repartidas entre los 10 talleres, pero 100 % flexible si el otro año son 5 Jefes o se crean talleres nuevos)

> **Bienes Patrimoniales ya no está en SIGI** (dic. 2026): ahora es un sistema aparte que se instala solo en la PC de la persona encargada del inventario, sin usuario ni contraseña.

### ¿Por qué tiene estas reglas base de diseño?
- **Pensado para relevo de practicantes y nuevas funciones sin romper lo viejo:** En un colegio público es muy probable que mañana quieras agregar un botón/reporte nuevo o que otro practicante tome la posta. Por eso todos los módulos usan **exactamente el mismo molde interno de carpetas** (`Models`, `Services`, `Controllers`, `Requests`, `Imports`, `Exports`, `Reports`, `Jobs`, `Policies`, `Routes` y `resources/js/pages/{Modulo}`) y está **prohibido hacer archivos gigantes mezclados**: cada tarea tiene su propio archivo corto para poder enchufar funciones nuevas sin destripar lo que ya funciona.
- **Preparado para crecer sin rehacer nada:** Más adelante se sumarán roles como *Secretaría*, *Biblioteca* o *Archivo Histórico y Actas*. La base queda lista desde hoy para agregar roles y módulos sin tocar ni perder los datos anteriores.

---

## 2. El Stack Tecnológico explicado en sencillo (¿Qué es cada pieza y para qué sirve?)

No necesitas saber programar estas herramientas, pero sí saber **por qué están ahí y qué problema resuelven**:

| Pieza tecnológica | ¿Qué es en palabras simples? | ¿Por qué se eligió para SIGI? |
|---|---|---|
| **Monolito Modular** | Un solo sistema instalado en un solo servidor (VPS), pero dividido por dentro en **5 departamentos independientes** (`Modules/`). | Es mucho más barato y fácil de mantener que tener 5 sistemas separados (microservicios), pero mantiene el orden interno para que ni el agente ni futuros practicantes mezclen cables. |
| **PHP 8.4+ y Laravel 12** | El "motor" interno del sistema (donde viven las reglas de negocio, permisos y seguridad). | Es el entorno web más ordenado, documentado y seguro que existe hoy; además, los agentes de IA programan excelente en Laravel porque sigue convenciones muy claras. |
| **PostgreSQL 16+** | La bóveda donde se guardan todas las tablas y registros (la base de datos). | Se eligió en vez de MySQL porque PostgreSQL permite poner **candados reales dentro de la base de datos**: prohibir borrados con *triggers*, validar formatos de DNI/SIAGIE y garantizar que jamás existan dos años escolares activos a la vez. |
| **React 19 + TypeScript + Inertia.js v2** | La parte visual que usa el trabajador en el navegador y el puente que la conecta con Laravel. | **React + Inertia** hacen que el sistema se sienta rápido y fluido (sin pantallazos blancos al cambiar de menú o al usar el lector de barras). **TypeScript** revisa que los datos coincidan antes de mostrarlos, evitando errores tontos en pantalla. |
| **Tailwind CSS v4 + Lucide** | Las herramientas de diseño visual, botones, tablas e íconos minimalistas. | Permiten clavar exactamente tu paleta institucional sobria (color vino, fondo papel cálido, cero sombras infladas ni aspecto genérico). |
| **Spatie Permission** | El guardián de roles y permisos. | Permite asignar varios cargos a una misma persona y controlar qué botones y acciones tiene permitidos cada rol. |
| **Maatwebsite Excel + DomPDF** | Los generadores de archivos Excel y PDF. | Sirven para importar nóminas con vista previa de errores y exportar listas de matrícula, deudores, fichas históricas e informes de inventario. |
| **Conexión Google Drive (OAuth 2 + Colas)** | El mensajero en segundo plano hacia tu cuenta dedicada de Google Drive. | Recibe las páginas de los vouchers de pago, las sube automáticamente a Google Drive ordenadas por año/taller y **limpia el archivo temporal del VPS** para no llenar el disco del servidor. |
| **Pest (Testing)** | El robot probador automático. | Antes de dar por terminado cualquier módulo, corre pruebas automáticas para comprobar que los permisos, reglas y candados funcionen de verdad. |

---

## 3. Las 5 Reglas de Oro Inquebrantables del Sistema

### Regla 1: Cero Borrado Físico (4 capas de seguridad)
En SIGI **jamás se elimina físicamente un registro** (ni estudiantes, ni matrículas, ni pagos, ni personal, ni tampoco archivos viejos en Google Drive).
- **¿Cómo se maneja cuando algo ya no vale?** Se desactiva (`activo = false`), se pasa a baja (`en_baja = true`), se cierra su periodo (`fecha_fin`) o se anula/revierte guardando **quién lo hizo, cuándo y por qué motivo**.
- **¿Por qué 4 capas?** Porque incluso si un programador futuro se equivoca y escribe `borrar()`, el sistema lo frena en el código, en el constructor de consultas, en las llaves foráneas y, como último muro, en el propio motor PostgreSQL. Además, las tablas de historial (`audit_log`, `bienes_historial`, `cambios_taller`, `comunicaciones_apoderado`) son de **solo agregar**: ni siquiera aceptan modificar renglones pasados.

### Regla 2: Varios roles por persona, pero UN solo rol activo en pantalla
En el colegio una misma persona puede ser, por ejemplo, *Oficinista* y *Jefe de Taller* a la vez, o rotar de cargo el próximo año.
- **Cómo funciona:** En el menú lateral tiene un **selector de Cargo / Rol activo**. Si elige *Oficinista*, el sistema oculta todo lo de Talleres y evalúa sus permisos **únicamente como Oficinista** (para no saturar la pantalla ni permitir clics accidentales en otro módulo). Si una persona solo tiene un rol, se muestra como texto limpio sin desplegable.
- **Historial intacto:** Cuando se le quita un rol a alguien, no se borra que lo tuvo; se cierra su línea de tiempo en `historial_roles_usuario` con `fecha_fin` y motivo.

### Regla 3: Cuentas blindadas y controladas solo por el Administrador
- **Cero registro público y cero cambio de contraseña propia:** Nadie se crea cuenta solo, y ningún usuario puede cambiar su propia contraseña (se quitó esa opción del menú lateral). Solo el Administrador crea cuentas (siempre amarradas a una ficha de Personal), entrega o cambia usuario/contraseña y puede **forzar el cierre de sesión inmediato** si hace falta.
- **Bloqueo automático:** Si una cuenta se queda sin ningún rol activo, se bloquea sola sin perder nada de lo registrado. Si el encargado deja el colegio, el Administrador la bloquea a mano.
- **Usuario de prueba seguro:** El usuario `admin` / `admin` con los 4 roles solo existe en la computadora de desarrollo/pruebas (`local`/`testing`); está prohibido que se cree en el servidor real del colegio.

### Regla 4: Selector de Año Escolar (Módulos anuales vs. continuos)
En el menú lateral siempre está visible el **Año Escolar** (`planificado`, un único año `activo` a la vez, o `cerrado`):
- **Módulos Anuales** *(cambian según el año elegido)*: Oficina y Matrícula, Gestión de Talleres, y la estructura anual de Administración (secciones y asignación de Jefes de Taller).
- **Módulo Continuo** *(es uno solo a lo largo de los años)*: Gestión de Personal.
- **Candado de Año Cerrado:** Cuando el Administrador cierra un año escolar, todos los módulos anuales quedan en **modo solo lectura**, con **una única excepción en todo el sistema**: **únicamente la Subdirectora de Talleres** puede registrar el pago tardío y subir el voucher de una deuda atrasada cuando el alumno se acerca a su oficina a regularizar (`regularizado_en_anio_cerrado = true` con la fecha real del voucher). Para los Jefes de Taller y demás roles, un año cerrado es 100 % solo lectura. En un año cerrado nadie puede revertir ni alterar pagos ya registrados.

### Regla 5: Auditoría silenciosa de todo
Cada creación, edición, baja, cambio de taller o corrección deja huella automática en `audit_log`: usuario, rol que tenía activo en ese momento, fecha/hora, dirección IP, valores anteriores, valores nuevos y motivo (sin guardar nunca contraseñas).

---

## 4. Cómo funciona cada Módulo y cómo se conectan

```mermaid
flowchart TD
    PER["Módulo: Gestión de Personal (Continuo)"]
    ADM["Módulo: Administración y Configuración"]
    OFI["Módulo: Oficina y Matrícula (Anual)"]
    TAL["Módulo: Gestión de Talleres (Anual)"]
    DRV["Google Drive Dedicado (Vouchers)"]

    PER -->|"Lista de personal para derivación de documentos"| OFI
    ADM -->|"Años, grados, secciones y catálogo de talleres"| OFI
    ADM -->|"Años, talleres y qué Jefe ve cada taller"| TAL
    OFI -->|"Evento EstudianteMatriculado + datos y celular apoderado"| TAL
    TAL -->|"CambioSeccionService (mismo grado)"| OFI
    TAL -->|"Subida en 2do plano de vouchers cortados"| DRV
```

> [!NOTE]
> **¿Por qué pusimos Personal antes que Administración en el orden de construcción?** Porque ninguna cuenta de usuario en Administración puede existir sin estar vinculada primero a una ficha de Personal (`personal_id`). Construyendo Personal primero, cuando probemos Administración ya podremos crear cuentas reales sin trabas. *(Histórico: desde dic. 2026 las cuentas ya no se vinculan a Personal.)*

---

### Módulo A (Fase 2): Gestión de Personal (Plana Institucional)
- **¿Quién lo usa?** La **Oficinista** (desde dic. 2026; antes lo operaba el Administrador).
- **¿Qué hace?** Lleva el padrón oficial de directivos, docentes, auxiliares y administrativos, **tengan o no cuenta en el sistema**.
- **¿Qué guarda?** Nombres, apellido paterno y materno, DNI de 8 dígitos (opcional si está pendiente de regularizar, único si se llena), celular, especialidad, cargo, aulas a cargo (texto opcional pensado para Auxiliares), condición laboral (*Nombrado* o *Contratado*), fecha de ingreso, lista flexible/editable de áreas o cursos con sus horas, y cálculo automático del total de horas.
- **Funciones clave:** Importación masiva desde Excel (con vista previa y detector de errores antes de guardar) e inactivación con fecha de cese y motivo (que dispara el bloqueo automático si esa persona tenía usuario).

---

### Módulo B (Fase 3): Administración y Configuración del Sistema
- **¿Quién lo usa?** Exclusivamente el Administrador del Sistema.
- **¿Qué hace?**
  1. **Usuarios y credenciales:** Crea cuentas escribiendo el nombre del encargado (ya no hace falta ficha de Personal), asigna/retira uno o varios roles (guardando historial con fecha inicio/fin), cambia usuario o contraseña para entregar credenciales nuevas, bloquea/desbloquea cuentas manualmente y fuerza el cierre de sesión.
  2. **Años escolares y estructura:** Abre un nuevo año escolar, activa el vigente, cierra el anterior (pasándolo a solo lectura) y configura las secciones habilitadas por grado (1.º a 5.º, letras A–G editables por año).
  3. **Catálogo de Talleres y Jefes:** Crea nuevos talleres, les cambia el nombre o los desactiva sin perder su historial, y asigna de forma flexible qué talleres tiene a cargo cada Jefe de Taller en cada año escolar (cerrando con `fecha_fin` si reasigna a mitad de año).
  4. **Sin respaldos:** SIGI no hace copias de seguridad de la base de datos; si falla el disco, se pierden los datos.

---

### Módulo C (Fase 4): Oficina y Matrícula
- **¿Quién lo usa?** Oficinista.
- **¿Qué hace?**
  1. **Ficha única del estudiante + Matrícula anual:**
     - La llave real es el **ID interno** del sistema.
     - **Documento de identidad flexible** (para alumnos peruanos, extranjeros o en trámite): `tipo_documento` (*DNI* de 8 dígitos exactos, *Carnet de Extranjería*, *Pasaporte* u *Otro* alfanumérico de 4 a 15 caracteres) + `numero_documento`. Es opcional si está pendiente y único solo cuando se llena. Lo mismo aplica para el **Apoderado** (quien además guarda teléfono para WhatsApp).
     - **Código SIAGIE (14 dígitos):** Campo independiente, opcional y único solo si se llena. **Prohibido autogenerarlo** (nunca `000000 + DNI`).
     - **Autollenado al matricular:** En *Nueva matrícula*, apenas se escribe el DNI/CE/pasaporte o el código SIAGIE, si el alumno ya está en SIGI aparecen solos sus datos y los de su apoderado; solo se elige grado y sección. Si es nuevo, se llena a mano. (Reemplaza a la antigua *Ratificación*; esas matrículas ahora se ven como **Continuador**.)
     - **Estados sin borrado:** Marcar *Trasladado* o *Retirado* (con fecha y motivo) sin eliminar jamás la ficha; el alumno pasa solo a *Trasladados y Retirados* de Talleres. Ya no existe *Anular matrícula*.
     - **Excel y PDF:** Importación compatible con nóminas SIAGIE (con vista previa de errores) y exportación en Excel/PDF de nóminas por año, grado y sección.
  2. **Derivación de documentos:** Registro correlativo anual de documentos ingresados y derivados (número, fecha de ingreso, documento, tipo, asunto, destino, fecha de derivación, observación), donde el **interesado** se elige limpiamente entre: una persona de *Gestión de Personal*, un *Apoderado* o *texto libre*.

---

### Módulo D (Fase 5): Gestión de Talleres (Subdirectora + Jefes + Google Drive)
- **¿Quién lo usa y cuál es la diferencia exacta de permisos?**
  - **Subdirectora de Talleres:** Ve los 10 talleres. **Es la única que puede crear y editar los conceptos de pago y sus montos por taller y año**; gestiona el *Módulo Formativo* de cada taller y grado; asigna taller a ingresantes de 1.º o traslados; aprueba y registra cambios de taller; también puede registrar pagos; consulta/exporta la **Lista global de deudores por año** (Excel/PDF); imprime la **Ficha individual histórica de deudas** del alumno (PDF); y envía recordatorios por **WhatsApp**.
  - **Jefe de Taller:** Ve **únicamente** los talleres que tiene asignados en ese año escolar. **No puede crear ni tocar conceptos ni montos**; su labor es consultar sus listas y registrar los pagos (vouchers) de sus alumnos.
- **Continuidad automática de taller y cambios en enero:**
  - Al matricular a un alumno antiguo, el sistema **hereda automáticamente el último taller que llevó** y le genera sus cuotas pendientes según los conceptos de ese año. Solo ingresantes de 1.º y traslados requieren asignación manual por primera vez.
  - **Cambio de taller:** Habitual en enero/febrero al iniciar el año, pero sin trabas rígidas de calendario en base de datos para permitir excepciones autorizadas por Dirección. Siempre guarda en `cambios_taller`: taller origen → taller destino, sección origen → sección destino, fecha, **motivo obligatorio en texto libre** y si hubo **transferencia de cuota**. Si cambia de sección, le pide a Oficina actualizar la sección de su matrícula validando que sea **siempre dentro del mismo grado**. *(Seguro técnico interno: si en ese mismo enero se equivocaran al cambiarlo o el apoderado se arrepintiera a los pocos días y lo regresaran a su taller inicial, el sistema reutiliza sus conceptos anteriores sin lanzar error).*
- **Comunicaciones por WhatsApp (sin APIs de pago):**
  - Abre enlace directo `wa.me/51...` al teléfono del apoderado con mensaje prellenado (datos del alumno, grado/sección, taller y detalle de deuda) editable antes de confirmar. Al confirmar, guarda en `comunicaciones_apoderado` fecha, hora, asunto, mensaje y usuario, incrementando automáticamente el **contador de llamadas de atención**.

#### Flujo de Vouchers en Lote + Google Drive + "¿Qué pasa si se equivocan?"
1. **Dos formas cómodas de registrar pagos:**
   - **Modo Lote (PDF escaneado de corrido):** Escanean 15 o 30 vouchers juntos en un solo PDF y lo suben. La pantalla se divide en dos: a la **izquierda** muestra grande la Página 1 ya cortada; a la **derecha** eligen al alumno del taller, escriben N.º de voucher y fecha mirando la imagen al costado y dan Enter para guardar y pasar a la Página 2.
   - **Modo Individual rápido:** Si llega un alumno suelto, pueden registrar N.º y fecha, y opcionalmente tomar foto desde el celular o pegar captura con `Ctrl+V` desde WhatsApp Web.
2. **Almacenamiento en Google Drive sin llenar el VPS:**
   - Al guardar, la página cortada se recibe en una carpeta temporal del VPS en una fracción de segundo para no hacer esperar al usuario. En segundo plano, una cola interna la sube a `SIGI_Evidencias/{Año}/{Taller}/{Grado y sección}/` en tu cuenta dedicada de Google Drive, guarda la referencia en la base de datos y **borra el archivo temporal del VPS**.
3. **Todos los salvavidas si alguien se equivoca (`¿qué pasa si se equivoca?`):**
   - **Si se equivoca en pleno Modo Lote** (ej. en la página 4 eligió a Pérez en vez de Paredes): clic en **"← Volver a la página anterior / Corregir"**; deshace esa asignación al instante y le devuelve la página 4 en pantalla sin volver a subir el PDF.
   - **Si metió una hoja al revés, en blanco o un voucher cubre 2 conceptos:** botones en pantalla para **Rotar 90°**, **Saltar página en blanco** o **Mantener esta misma página para otro concepto/alumno** antes de avanzar.
   - **Si se da cuenta días después (mientras el año escolar esté ACTIVO):**
     - *Error al digitar N.º/fecha o imagen borrosa:* opción **"Corregir datos / Reemplazar voucher"** pidiendo **motivo obligatorio**. El archivo anterior en Google Drive **no se elimina** (queda referenciado en el historial de auditoría respetando el cero borrado) y el pago queda apuntando al voucher corregido.
     - *Se lo cargó al alumno equivocado:* opción **"Revertir pago a deuda"** pidiendo **motivo obligatorio**. El concepto vuelve a figurar como `deuda` y todo el rastro (quién lo puso, quién lo revirtió y por qué) queda grabado en `audit_log`.
   - **Cuando el año escolar se CIERRA:** queda 100 % blindado contra ediciones o reversiones; los Jefes de Taller solo pueden mirar, y **únicamente la Subdirectora de Talleres** tiene habilitado registrar el pago y subir el voucher de aquellas deudas pendientes cuando el alumno regresa a su oficina a ponerse al día.

---

### ~~Módulo E: Bienes Patrimoniales~~ — ahora es un sistema aparte
- Desde diciembre de 2026 el inventario de bienes se lleva en el sistema **Bienes Patrimoniales**, que se instala solo en la PC de la persona encargada (Windows), entra directo sin usuario y guarda un inventario acumulativo (sin año escolar). SIGI ya no tiene ese módulo, ni el cargo *Auxiliar de Bienes*, ni la *Supervisión de Bienes* del Jefe de Taller.

---

## 5. Identidad Visual Obligatoria (Resumen de tu Sección 6)

Para que el sistema se vea institucional, limpio y serio (nunca como plantilla genérica recargada):
- **Colores con tokens cerrados:** Fondo papel cálido (`#FAF9F6`), tablas/tarjetas blancas (`#FFFFFF`) con bordes finos de 1 px (`#E6E3DC`), cabeceras suaves (`#F3F1EC`), texto tinta (`#1C1B19`) y acento institucional **vino Politécnico (`#8B1E1E`)** usado con sobriedad (5–10 % de la pantalla: botón primario y barra activa del menú). Incluye **Modo Oscuro** opcional.
- **Estados en tablas sin adornos chillones:** Nada de semáforos verdes brillantes ni globos de colores; solo tipografía limpia (`text-mute` al día, `text-debt` con deuda, `text-pend` pendiente).
- **Tipografías:** *Source Serif 4* para títulos y métricas grandes, *Inter* para tablas y formularios, y *JetBrains Mono* en recuadro fino para códigos (DNI/documento, SIAGIE, código único, voucher).
- **Cero sombras, cero degradados, cero emojis**, esquinas discretas de 4 px e íconos finos de Lucide (16 px). El escudo del colegio no recarga la web; se reserva para el membrete opcional de reportes PDF impresos.
- **Sidebar izquierdo (248 px):** Encabezado tipográfico *SIGI · Politécnico*, selector de Año Escolar, selector de Rol Activo, navegación filtrada según el rol activo (`Settings`, `Users`, `FileText`, `Wrench`), y al pie únicamente alternador Modo Claro/Oscuro y Cerrar Sesión.

---

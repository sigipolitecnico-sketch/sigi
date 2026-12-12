# Conexiones Oficiales entre Módulos y Servicios Externos

Prohibido importar modelos de otro módulo, definir relaciones Eloquent cruzadas o hacer `DB::table()` / `JOIN` sobre tablas ajenas. Toda interacción cruza exclusivamente por estos contratos y eventos:

| Módulo origen | Módulo destino | Tipo | Qué comparten / Qué dispara |
|---|---|---|---|
| Administración | Oficina | Contrato `AnioEscolarService` | Consultar años escolares, si un año está cerrado, grados y secciones activas para matricular |
| Administración | Talleres | Contratos `AnioEscolarService`, `TalleresCatalogoService` | Año activo/cerrado, catálogo de talleres y talleres vigentes asignados a cada Jefe de Taller |
| Administración | Todos los anuales | Evento `AnioEscolarCerrado` | El año pasa a modo solo lectura (salvo regularización de deuda atrasada por la Subdirectora) |
| Personal | Oficina | Contrato `PersonalLookupService` | Seleccionar personal del colegio como "interesado" en la derivación de documentos |
| Oficina | Talleres | Contrato `EstudiantesLookupService` | Datos del estudiante, matrícula (grado y sección) y teléfono del apoderado para recordatorios por WhatsApp |
| Oficina | Talleres | Evento `EstudianteMatriculado` | Talleres hereda el último taller cursado (si es antiguo) y genera las deudas de los conceptos vigentes |
| Talleres | Oficina | Contrato `CambioSeccionService` | Al cambiar de taller, actualiza la sección de la matrícula validando que sea siempre dentro del mismo grado |
| Talleres | Oficina | Contrato `SincronizacionMatriculaTalleresService` | Desde la carga masiva de estudiantes en Gestión de Talleres, crea/actualiza la ficha de estudiante y su matrícula activa en Oficina (o marca retiro/traslado) sin violar fronteras de tablas |
| Consola (`sigi:carga-inicial`) | Administración | Contrato `PreparacionAnioEscolarService` | Preparar el año escolar de una base nueva: grados, catálogo de talleres, roles, año activo y secciones (idempotente; se niega si ya hay otro año activo) |
| Consola (`sigi:carga-inicial`) | Talleres | Contrato `ImportacionSiagieService` | Importar un reporte SIAGIE por sección: leer cabecera (grado y sección) → previsualizar → confirmar, reutilizando la importación de Talleres |
| Talleres | Google Drive dedicado | Job asíncrono (`Queue`) | Sube evidencias de vouchers cortadas/optimizadas a `SIGI_Evidencias/{Año}/{Taller}/{Grado y sección}/`, guarda `evidencia_drive_id` y limpia el temporal del VPS (backoff progresivo `60s/300s/900s`) |

> **Bienes Patrimoniales** ya no es un módulo de SIGI (dic. 2026): se retiraron sus conexiones (`AnioEscolarService` y `TalleresCatalogoService` hacia Bienes, y `BienesTallerSupervisionService` hacia Talleres). Ahora es un sistema aparte sin ningún vínculo con SIGI.

> **Cuentas sin ficha (dic. 2026):** Administración ya no consulta Personal para las cuentas (se retiraron la conexión `PersonalLookupService` → Administración y el evento `PersonalInactivado`). Las cuentas guardan el nombre del encargado en texto (`usuarios.nombre_encargado`).

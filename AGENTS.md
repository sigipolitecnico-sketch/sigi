# AGENTS.md — Contrato Obligatorio del Agente de Desarrollo (SIGI)

**Proyecto:** SIGI — I.E. Politécnico Rafael Santiago Loayza Guevara  
Este archivo es el contrato técnico y funcional obligatorio (equivalente a `REGLAS.md`). Si una instrucción futura contradice este documento, avisa al usuario y espera confirmación explícita antes de escribir código.

**Documentos de referencia obligatoria en `docs/`:**
- `docs/ESPECIFICACION_FUNCIONAL.md` — Reglas de negocio detalladas de los 4 módulos.
- `docs/SISTEMA_DISENO.md` — Paleta, tokens Tailwind v4, tipografía, medidas e iconografía obligatorias.
- `docs/ESQUEMA_BD.md` — Propiedad de tablas y columnas en PostgreSQL 16+.
- `docs/CONEXIONES.md` — Únicos contratos (`Contracts/`) y eventos (`Events/`) permitidos entre módulos.
- `docs/GUIA_MAESTRA_SIGI.md` — Contexto general y propósito de cada decisión en lenguaje claro.

---

## 0. Cómo trabaja el agente
1. **Una tarea a la vez:** los 4 módulos (`Administracion`, `GestionPersonal`, `OficinaMatricula`, `GestionTalleres`) ya están construidos; todo cambio nuevo se trabaja como una fase propia (inventario → propuesta de cambios a este archivo y a `docs/` → aprobación → programar → pruebas → resumen).
2. **Pausa obligatoria entre fases:** Ninguna fase o cambio se da por terminado sin `php artisan test` y compilación frontend sin errores. Al cerrar una fase, entrega resumen y **espera aprobación explícita del usuario** antes de empezar la siguiente.
3. **Entrega completa por módulo:** Migraciones (si faltara alguna nueva sin editar las ya aplicadas), modelos, services, contracts, listeners, policies, form requests, controladores, rutas, páginas Inertia/React y tests Pest.
4. **Cero invención:** No instalar paquetes fuera de la sección 1 sin preguntar. Ante cualquier duda funcional, pregunta al usuario antes de asumir reglas.

---

## 1. Stack (cerrado)
- **Backend:** PHP 8.4+, Laravel 12 (starter kit oficial Inertia + React + TypeScript), PostgreSQL 16+.
- **Frontend:** React 19 + TypeScript + Inertia.js v2, Tailwind CSS v4 + componentes propios `components/sigi/` + `lucide-react`, Node 22 LTS o superior + Vite.
- **Paquetes autorizados:** `spatie/laravel-permission`, `maatwebsite/excel`, `barryvdh/laravel-dompdf`, `setasign/fpdf` (PDF de listas largas), `pdfjs-dist` / `pdf-lib` (visor y división de páginas PDF en Modo Lote de vouchers), cliente/driver Google Drive API v3 con OAuth 2.0 (para subida en cola de vouchers en `GestionTalleres`).
- **Testing:** Pest (`RefreshDatabase`).

---

## 2. Arquitectura: Monolito Modular y Molde Interno Idéntico
- Módulos en `app/Modules/{Administracion, GestionPersonal, OficinaMatricula, GestionTalleres}` más `Shared`. Namespace `App\Modules\...`.
- **Molde interno obligatorio e idéntico en TODOS los módulos (prohibido improvisar estructuras distintas por módulo):**
  - **Backend (`app/Modules/{Modulo}/`):**
    - `Database/Migrations/` y `Database/Seeders/`
    - `Models/` — Modelos Eloquent propios del módulo (extienden `Shared\Models\BaseModel`).
    - `Services/` — **Una clase enfocada por caso de uso o subdominio** (ej. `AutollenadoMatriculaService`, `ModoLoteVoucherService`, `CambioSeccionService`). **Prohibido** crear mega-servicios ("clases Dios" de miles de líneas) que mezclen todo el módulo.
    - `Http/Controllers/` — Controladores delgados separados por recurso o flujo (máx. ~150–200 líneas; un controlador por responsabilidad).
    - `Http/Requests/` — Un `FormRequest` de validación por acción de escritura.
    - `Policies/` — Autorización basada en permisos del `rol_activo`.
    - `Imports/` y `Exports/` — Clases de `maatwebsite/excel` (cuando el módulo importe/exporte Excel).
    - `Reports/` y `Resources/views/pdf/` — Generadores de PDF (`barryvdh/laravel-dompdf`) y sus plantillas Blade cargadas automáticamente con namespace `{modulo_snake}::pdf.{vista}` por `ModuloServiceProvider`. **Listas que pueden tener cientos o miles de filas** (deudores, nómina, derivaciones) NO usan dompdf: usan `Shared/Support/PdfTablaRapida` (FPDF, escribe fila por fila). Con dompdf, 650 deudores pasaban el límite de 30 s del servidor. Todo reporte nuevo de listas debe usar `PdfTablaRapida` y tener una prueba con miles de filas (ver `tests/Feature/Shared/PdfListasLargasTest.php`).
    - `Jobs/` — Tareas en cola del módulo (ej. subida a Google Drive).
    - `Console/Commands/` — Comandos Artisan propios del módulo (delgados: solo llaman a sus Services).
    - `Contracts/`, `Events/` y `Listeners/` — Únicas puertas de comunicación con otros módulos.
    - `Routes/web.php` — Rutas del módulo (cargadas automáticamente bajo middleware `web` por `ModuloServiceProvider`).
    - `Providers/{Modulo}ServiceProvider.php` — Extiende `ModuloServiceProvider`; registra bindings de `Contracts/`, `Policies` y `Listeners`.
  - **Frontend (`resources/js/`):**
    - `resources/js/components/sigi/` — Componentes visuales editoriales compartidos en todo el colegio (botones, tablas, badges de código mono, modales, selectores, layout sidebar) para cero duplicación visual.
    - `resources/js/pages/{Modulo}/` — Páginas Inertia organizadas por subcarpeta de recurso/flujo.
    - `resources/js/modules/{Modulo}/{components,hooks,types}/` — Piezas y tipos TypeScript exclusivos de ese módulo.
  - **Pruebas (`tests/`):**
    - `tests/Feature/{Modulo}/` — Un archivo de test Pest por caso de uso o flujo del módulo.
- **Regla de crecimiento limpio (Abierto a extensión, cerrado a destrozos):** Cuando en el futuro se pida una nueva función en un módulo existente, se agrega creando nuevas clases pequeñas (`Service` / `Controller` / `Report` / `Export` + permiso en `Permisos::MATRIZ` + test en `tests/Feature/{Modulo}/`) en sus cajones correspondientes, evitando reescribir flujos ya probados.
- **Propiedad exclusiva de tablas:** Cada tabla pertenece a un único módulo (`docs/ESQUEMA_BD.md`). Solo ese módulo lee y escribe directamente en ella.
- **Comunicación entre módulos:** Exclusivamente mediante interfaces en `Contracts/` del módulo dueño o eventos en `Events/` (`docs/CONEXIONES.md`). **Prohibido:** importar modelos de otro módulo, relaciones Eloquent entre módulos, `DB::table()` o `JOIN` sobre tablas ajenas.
- **Comandos que coordinan varios módulos** (`app/Console/Commands/`, ej. `sigi:carga-inicial`, `sigi:diagnostico`): son delgados y solo llaman a `Contracts/` de los módulos. Prohibido usar ahí modelos, seeders, `Imports/` o `DB::table()` de los módulos.
  - **Única excepción:** `sigi:demo` puede llamar a los seeders demo de cada módulo, y solo funciona con `APP_ENV=local` o `testing` (en producción se niega a ejecutarse).
- **Reportes multimódulo:** El módulo que genera el reporte solicita datos por contrato y los cruza en memoria.
- **`Shared`:** Contiene únicamente infraestructura transversal (modelo base, auditoría, macros de migración, protecciones, middlewares base, layout base de PDF). Prohibido meter lógica de negocio en `Shared`.

---

## 3. Cero borrado físico (4 capas, todas obligatorias)
1. **Base de datos:** Toda clave foránea usa `->restrictOnDelete()`. Prohibido `cascadeOnDelete()`, `nullOnDelete()` y `onDelete('cascade')`.
2. **Modelo:** Todo modelo de dominio extiende `Shared\Models\BaseModel` (o usa `RegistroProtegido`). `delete()`, `forceDelete()` y `destroy()` lanzan `BorradoFisicoProhibido`. Prohibido `SoftDeletes`.
3. **Query Builder:** `Modelo::query()->delete()` y `forceDelete()` lanzan `BorradoFisicoProhibido` (`BuilderSinBorrado`).
4. **Triggers PostgreSQL:** Toda migración de dominio invoca `ProtegeBorrado::en($tabla)` tras crear la tabla (bloquea `DELETE` y `TRUNCATE`). Las tablas de historial inmutable invocan `ProtegeBorrado::soloAgregar($tabla)` (bloquea además `UPDATE`).
- **Cómo dar de baja/anular:** Usar `activo = false`, `en_baja = true`, cerrar vigencia con `fecha_fin` o completar columnas de anulación (`anulado_por`, `anulado_en`, `motivo_anulacion`). En Google Drive (o la carpeta del servidor) tampoco se eliminan evidencias anteriores al reemplazar un voucher (el `evidencia_drive_id` previo queda en `audit_log`). **Al revertir un pago a deuda**, su voucher se desvincula del pago y se **mueve** a la carpeta `{Año}/Revertidos` (en Drive o en `storage/app/private/evidencias_local/`), nunca se borra; la ubicación nueva queda en `audit_log`.
- **Retiro de funciones:** al retirar una función aprobada por el usuario, una migración nueva puede eliminar su tabla **solo si está vacía**; si tiene filas, la tabla se conserva sin uso. También pueden quitarse del catálogo de Spatie los permisos retirados.
- **Única excepción técnica de borrado en BD:** Tablas pivote internas de Spatie (`model_has_roles`, `model_has_permissions`, `role_has_permissions`) y tablas efímeras del framework (`sessions`, `cache`, `jobs`). Al retirar un rol siempre se cierra la fila en `historial_roles_usuario`.
- **Tests en PostgreSQL:** Prohibido `DatabaseTruncation`; usar `RefreshDatabase`. En PostgreSQL cualquier `QueryException` aborta la transacción actual (`SQLSTATE 25P02`): **nunca pongas dos `expect(...)->toThrow(QueryException::class)` seguidos en el mismo test**; sepáralos en tests individuales.

---

## 4. Auditoría y trazabilidad
- Toda tabla de dominio usa `$table->auditoria()` (`creado_por`, `actualizado_por`, timestamps). Las que admiten anulación usan `$table->anulacion()`.
- `RegistroProtegido` completa autoría y escribe en `audit_log` cada creación y edición (ocultando siempre `password` y `remember_token`).
- Cambios sensibles (cambio de taller, reversión de voucher a deuda en año activo, anulación de derivación, retiro de rol) registran `motivo` mediante `AuditoriaService::registrar()`. Al registrar o corregir/adjuntar vouchers en `GestionTalleres` **solo el `monto` es obligatorio** (`voucher_numero`, `voucher_fecha`, `nota` y `motivo` son opcionales).
- Tablas de solo agregar (`soloAgregar`): `audit_log`, `cambios_taller`, `comunicaciones_apoderado`.

---

## 5. Año escolar y candado de año cerrado
- Estados en `anios_escolares`: `planificado`, `activo` (índice único parcial: solo uno a la vez), `cerrado`.
- **Módulos anuales:** `GestionTalleres`, `OficinaMatricula` y estructura anual de `Administracion` (`secciones`, `asignaciones_jefe_taller`). **Módulo continuo:** `GestionPersonal`.
- Un año `cerrado` es **solo lectura** en todos los módulos anuales mediante middleware/policy central (`anio.editable`), nunca con `if` sueltos controlador por controlador.
- **Única excepción en año cerrado:** **Únicamente la Subdirectora de Talleres** (permiso `talleres.pagos.regularizar_cerrado`) puede registrar el pago y adjuntar el voucher de una cuota que seguía en `deuda` (`voucher_fecha` real + `regularizado_en_anio_cerrado = true`). Prohibido revertir o reemplazar pagos ya registrados en año cerrado; para Jefes de Taller y demás roles un año cerrado es 100 % solo lectura.

---

## 6. Roles, permisos y cuentas
- Roles Fase 1 (`Administracion\Support\Permisos`): `administrador`, `oficinista`, `subdirectora_talleres`, `jefe_taller`. *(El rol `auxiliar_bienes` se retiró al separar Bienes Patrimoniales; sus asignaciones se cerraron en `historial_roles_usuario`.)*
- **Evaluación por rol activo:** Los permisos se evalúan **solo contra `session('rol_activo')`** (implementado en `Usuario::hasPermissionTo()`), jamás contra la unión de roles del usuario. El selector del sidebar cambia `rol_activo` sin cerrar sesión; si el usuario tiene 1 solo rol, se muestra como texto fijo.
- Fuente única: `Permisos::MATRIZ` aplicada con `RolesPermisosSeeder`. Prohibido `Role::create` o `Permission::create` fuera de ahí.
- Bloqueo automático (`bloqueado_en`, `motivo_bloqueo`) solo cuando el usuario queda con 0 roles activos. Si un encargado deja el colegio, el Administrador bloquea su cuenta a mano (el bloqueo por `PersonalInactivado` se retiró en dic. 2026).
- **Credenciales:** Sin autorregistro ni recuperación pública. **Ningún usuario cambia su propia contraseña** (prohibido agregar cambio de contraseña en el sidebar). Solo el Administrador crea cuentas (con `nombre_encargado` en texto libre, sin ficha de Personal), entrega/cambia usuario y contraseña, y fuerza cierre de sesión (`cierre_forzado_en`).

---

## 7. Reglas críticas por módulo (resumen ejecutivo)
- **Personal:** Lo opera la **Oficinista** (permisos `personal.*`; el Administrador ya no lo tiene). Totalmente independiente de `usuarios`. DNI de 8 dígitos opcional y único si se llena. Áreas/cursos editables con recálculo de `total_horas`. Importación Excel con vista previa.
- **Administración:** Gestiona cuentas de usuario **sin ficha de Personal**: al crearlas escribe en texto el `nombre_encargado`; se entra solo con el nombre de usuario (no con DNI), roles con historial, años escolares, grados (1ro..5to), secciones (A..G editables por año), catálogo de talleres, asignación histórica de Jefes por año. **SIGI no hace respaldos de la base de datos** (función retirada).
- **Oficina y Matrícula:** Llave real = `id`. Estudiantes y apoderados usan `tipo_documento` (`dni` 8 dígitos; `ce`, `pasaporte`, `otro` alfanumérico 4..15) + `numero_documento` opcionales y únicos si se llenan. `codigo_siagie` de 14 dígitos opcional y único (**jamás autogenerarlo**). **Autollenado en Nueva matrícula:** al escribir el documento (DNI/CE/pasaporte) o el código SIAGIE se completan los datos del estudiante y su apoderado si ya existen en SIGI (sin RENIEC); si no existen se llenan a mano. **Sin Ratificación** (retirada dic. 2026; el tipo `ratificacion` se muestra como "Continuador"). **No se anulan matrículas** (función retirada; las ya `anulada` se conservan como historial). La Oficinista marca Trasladado/Retirado con `EstadoMatriculaService`, la misma función que Talleres usa por el contrato `SincronizacionMatriculaTalleresService`. La importación SIAGIE de Oficina actualiza padrón y matrículas de Oficina sin alimentar módulos/nóminas de Talleres. Derivación de documentos con exactamente un interesado (`personal` | `apoderado` | `texto`).
- **Gestión de Talleres:**
  - **Solo la Subdirectora** crea/edita conceptos de pago y montos en vista propia `/talleres/conceptos` (`talleres.conceptos.gestionar`), acotados por **Taller y Grado** (`grado_ids`; todo el taller o grados específicos). Los **Módulos Ocupacionales** viven en `/talleres/modulos` con padrón orgánico activo y exportación PDF/Excel. Al definir conceptos o registrar/corregir pagos **solo el `monto` es obligatorio**. El Jefe de Taller solo ve sus talleres vigentes y registra/corrige pagos en año activo.
  - **Asignación Inicial** (`/talleres/asignacion`) divide en 2 tarjetas centradas: `Primeros (1ro)` vs `Traslados y otros grados (2do a 5to)`. Subdirección cuenta además con **Importar Estudiantes** (`/talleres/importar`, compatible con reporte oficial SIAGIE y plantilla propia, sincronizando estudiante/matrícula vía `SincronizacionMatriculaTalleresService`) y con **Trasladados y Retirados** (`/talleres/trasladados-retirados`, ocultos de listas operativas y de Jefes de Taller, con taller opcional `"Sin taller registrado"` corregible y reactivación reversible en año abierto, todo a cargo de la Subdirectora; al marcar la salida **nunca se borra el taller que el alumno ya tenía**).
  - Continuidad anual automática al matricular antiguos; cambio de taller en sección dedicada sin transferencia automática de cuota registra en `cambios_taller` y sincroniza sección en el mismo grado vía `CambioSeccionService` (reutilizando filas de `pagos_estudiante` si volviera a un taller previo del mismo año).
  - **Vouchers en Modo Lote PDF + Google Drive:** Visor partido (página cortada a la izquierda + filtros de Grado/Sección y asignación a la derecha) con botones para volver atrás/corregir, rotar 90°, saltar página y reutilizar página. Estados visuales de pago: `Pagó`, `Pago parcial` y `Sin registro` (sin métricas ni columnas `"Por cobrar"`). La evidencia se guarda temporalmente en local, un Job en cola con backoff progresivo la sube a `SIGI_Evidencias/{Anio}/{Taller}/` en Google Drive y **elimina el archivo temporal del VPS**. En año activo se permite corregir/reemplazar voucher (solo monto obligatorio; motivo opcional) o revertir a `deuda` con `motivo` obligatorio en auditoría.
  - Reportes PDF/Excel de pendientes/deudores, **vista en pantalla del historial individual del estudiante** (`/talleres/estudiantes/{id}/historial`) con registro puntual de **cuotas de años anteriores individuales** (pago o **deuda**: monto de la cuota, lo pagado —0 = la debe— y el **taller y grado de ESE año**; las deudas/parciales aparecen en Deudores en la fila del taller actual del alumno y lo pagado suma al taller de ese año; las cuotas de años anteriores **nunca** se crean como conceptos generales del año actual), **editables** (y **anulables con motivo**, sin borrar: estado `anulado`) por la Subdirectora mientras el año esté abierto, y **devoluciones de dinero** (solo Subdirectora, año abierto: monto, fecha, motivo obligatorio, constancia opcional y decisión obligatoria sin valor por defecto de si el alumno **sigue debiendo** la cuota; se guardan en `devoluciones_pago`, tabla de solo agregar, el pago original no se borra y lo devuelto deja de contar en el `Total Recaudado`), con la decisión obligatoria (sin valor por defecto) de si **cuentan en las estadísticas** del año (`cuenta_en_estadisticas`: si es sí, suman al `Total Recaudado` del año activo; si es no, solo figuran en el historial del alumno) + descarga de ficha histórica en PDF, y recordatorios `wa.me/51...` registrados en `comunicaciones_apoderado`.
- **Bienes Patrimoniales:** **ya no es parte de SIGI**: desde diciembre de 2026 es un sistema aparte, local (una PC con Windows), sin login, con su propio proyecto (`../bienes-patrimoniales`), base de datos e instalador. Prohibido volver a agregar en SIGI tablas, rutas, roles o vínculos con Bienes (talleres ↔ ambientes, supervisión de bienes del Jefe de Taller) sin aprobación de la usuaria.

---

## 8. Base de datos, código, interfaz y seguridad
- **BD:** Español sin tildes ni ñ, `snake_case`, tablas en plural, FK `{entidad}_id`, estados `string` con `CHECK`, dinero `decimal(10,2)`, datos flexibles `jsonb`. Migraciones aplicadas no se reescriben: se crea una nueva.
- **Código:** Dominio en español (`Estudiante`, `Matricula`, `Bien`) y sufijos técnicos en inglés (`Service`, `Policy`, `Controller`, `Request`, `Event`). Controladores delgados; lógica en `Services`; autorización con `Policies` y permisos (`can`), nunca `if ($user->hasRole(...))` en controladores o vistas. Importaciones Excel siempre con vista previa antes de confirmar.
- **Interfaz:** Cumplir al 100 % `docs/SISTEMA_DISENO.md` tomando como molde canónico aprobado `GestionTalleres` (`SigiSidebar` con botón `☰` arriba e íconos puros sin cajas de color, portadas centradas con `SigiHubCard`, estadísticas con dibujo escalonado en `SigiMetricRow`, etiquetas rectangulares sin punto en `SigiStatusText`, cero barras duplicadas de pestañas y cero textos largos).
- **Entornos:** `admin` / `admin` existe **solo** en `local` y `testing` (`UsuarioDesarrolloSeeder`). Prohibido crear credenciales por defecto en staging/producción. Contraseñas siempre con cast `hashed` y excluidas de `audit_log`.

# Guía para practicantes

**Paso a paso para modificar o ampliar SIGI y Bienes Patrimoniales sin dañar los datos**
I.E. Politécnico "Rafael Santiago Loayza Guevara" · Diciembre de 2026

Esta guía está escrita para alguien que **nunca ha trabajado con estos sistemas**. Síguela en orden. Sirve para los dos sistemas; cuando algo es distinto, se indica.

## Parte 1. Lo que debes saber antes de empezar

### 1.1 Los dos sistemas

| | SIGI | Bienes Patrimoniales |
|---|---|---|
| Para qué sirve | Matrículas, personal, talleres y pagos | Inventario de bienes del colegio |
| Dónde funciona | En un **servidor** (lo usan varias personas por el navegador) | En **una PC con Windows** (la usa una persona) |
| Repositorio en GitHub | `github.com/sigipolitecnico-sketch/sigi` | `github.com/sigipolitecnico-sketch/bienes-patrimoniales` |
| Usuarios y contraseñas | Sí (4 cargos) | No tiene |

### 1.2 Tres reglas que nunca se rompen

1. **Los sistemas están en uso.** Mientras tú programas, el personal sigue registrando alumnos, pagos y bienes. Tu trabajo **jamás** debe poner en riesgo esos datos.
2. **Nunca trabajas con los datos reales.** Programas y pruebas en **tu** computadora, con **datos de prueba**. Los datos reales solo están en el servidor (SIGI) o en la PC del encargado (Bienes), y no se copian a ninguna otra parte.
3. **Nada se borra.** Ni datos, ni archivos, ni versiones. La **versión 1.0** está protegida en GitHub. Tus cambios salen como versiones nuevas.

### 1.3 Palabras que vas a escuchar

| Palabra | Qué significa |
|---|---|
| **Repositorio** | La carpeta del proyecto guardada en GitHub, con todo su historial |
| **Clonar** | Descargar el repositorio a tu PC, conectado con GitHub |
| **Rama** | Una copia paralela del código donde haces tu cambio sin afectar la versión principal (`main`) |
| **Commit** | Guardar un cambio con una descripción |
| **Push** | Subir tus commits a GitHub |
| **Pull Request (PR)** | Pedir que tu rama se una a la versión principal; ahí se revisa |
| **Release** | Una versión publicada (v1.3, v2.0…) que se puede instalar |
| **Migración** | Un archivo que cambia la estructura de la base de datos (agregar una tabla o columna) |
| **Servidor** | La computadora donde funciona SIGI para todo el colegio |

## Parte 2. Preparar tu computadora (una sola vez)

### 2.1 Requisitos

- Windows 10 u 11 de 64 bits, **8 GB de RAM** o más y **15 GB libres**.
- Una **cuenta de GitHub propia** (gratis, en github.com).
- Que la persona responsable te dé **acceso al repositorio**: debe agregarte como colaborador desde la cuenta del colegio (*Settings → Collaborators → Add people*). Te llegará un correo para aceptar.

### 2.2 Programas que debes instalar

| Programa | Para qué | Dónde se descarga |
|---|---|---|
| **Git for Windows** | Descargar y subir el código (incluye la terminal **Git Bash**) | git-scm.com |
| **Node.js 22 LTS** | Compilar las pantallas | nodejs.org (elegir la versión LTS) |
| **Visual Studio Code** | Editor de código | code.visualstudio.com |
| **Google Chrome** o **Edge** | Probar el sistema | — |
| **VirtualBox** (solo para probar actualizaciones de SIGI) | Simular un servidor | virtualbox.org |

**No instales PHP ni PostgreSQL:** el proyecto los descarga solos, en una versión portable que no toca tu Windows.

**Extensiones de Visual Studio Code** (botón de cuadritos a la izquierda → buscar → *Install*):

- *Spanish Language Pack* (menús en español)
- *PHP Intelephense* (ayuda con PHP)
- *ESLint* y *Prettier* (revisan y ordenan el código de las pantallas)
- *Tailwind CSS IntelliSense* (ayuda con los estilos)
- *GitLens* (opcional: muestra quién cambió cada línea)

### 2.3 Configurar Git (una vez)

Abre **Git Bash** (menú Inicio → *Git Bash*) y escribe, con tus datos:

```
git config --global user.name "Tu Nombre"
git config --global user.email "tu-correo@ejemplo.com"
```

## Parte 3. Descargar el proyecto

### 3.1 Crear la carpeta de trabajo

Crea la carpeta **`C:\Proyectos`**. La ruta no debe tener espacios, tildes ni ñ: por eso no se usa *Escritorio* ni *Documentos*.

### 3.2 Clonar (no descargar como ZIP)

En **Git Bash**:

```
cd /c/Proyectos
git clone https://github.com/sigipolitecnico-sketch/sigi.git
```

Para Bienes, cambia `sigi` por `bienes-patrimoniales`. Deja el nombre de la carpeta tal cual (`sigi` o `bienes-patrimoniales`).

> **No uses "Download ZIP" para trabajar.** El ZIP no está conectado a GitHub: no podrías subir tus cambios. El ZIP solo sirve para leer el código o dárselo a una IA (Parte 6).

### 3.3 Preparar el entorno

En **PowerShell** (menú Inicio → *PowerShell*):

```
cd C:\Proyectos\sigi
powershell -ExecutionPolicy Bypass -File scripts\windows\instalar-entorno.ps1
```

Tarda de 10 a 20 minutos la primera vez. Descarga PHP 8.4 y PostgreSQL 16 en `C:\Proyectos\sigi-runtime` (los dos proyectos la comparten), crea las bases de datos de prueba e instala todo lo demás.

- **SIGI** queda con **datos de demostración** (alumnos y pagos inventados) y el usuario **`admin` / `admin`**, que solo existe en tu PC.
- **Bienes** queda con el inventario vacío. Para probar, usa un Excel inventado; nunca el inventario real.

### 3.4 Abrir el proyecto en Visual Studio Code

1. Visual Studio Code → *Archivo → Abrir carpeta* → `C:\Proyectos\sigi`.
2. Si pregunta "¿Confía en los autores?", responde *Sí*.
3. Abre la terminal integrada: menú *Terminal → Nueva terminal*. Arriba a la derecha de la terminal, en la flecha junto al **+**, elige **Git Bash**.
4. En esa terminal, escribe **siempre al abrirla**:
   ```
   source ../sigi-runtime/env.sh
   ```
   Así la terminal encuentra PHP y la base de datos de prueba.

### 3.5 Encender el sistema en tu PC

- **SIGI:** doble clic en `scripts\windows\iniciar-sigi.bat`. Se abre http://127.0.0.1:8000; entra con `admin` / `admin`.
- **Bienes:** doble clic en `scripts\windows\iniciar-bienes.bat`. Se abre http://127.0.0.1:8000 (sin login).
- **Para ver tus cambios de pantallas al instante**, abre otra terminal (Git Bash) y escribe `npm run dev`. Déjala abierta mientras trabajas.
- Si reiniciaste la PC y algo no conecta a la base de datos, vuelve a abrir el `.bat` de inicio (enciende PostgreSQL).

## Parte 4. Conocer el proyecto (antes de cambiar nada)

### 4.1 Lee en este orden

1. **`AGENTS.md`** (en la raíz): las reglas obligatorias. Es corto. Léelo completo.
2. **`docs/ESPECIFICACION_FUNCIONAL.md`**: qué hace cada módulo y sus reglas.
3. **`docs/ESQUEMA_BD.md`**: las tablas de la base de datos.
4. **`docs/CONEXIONES.md`** (solo SIGI): cómo se comunican los módulos entre sí.
5. **`docs/SISTEMA_DISENO.md`**: colores, letras y componentes de las pantallas.

### 4.2 Dónde está cada cosa

| Carpeta | Qué contiene |
|---|---|
| `app/Modules/<Modulo>/` | Todo lo de un módulo: modelos, servicios, controladores, rutas, migraciones |
| `app/Modules/<Modulo>/Services/` | La lógica (las reglas del negocio) |
| `app/Modules/<Modulo>/Http/Controllers/` | Reciben lo que pide la pantalla y llaman al servicio |
| `app/Modules/<Modulo>/Database/Migrations/` | Cambios a la base de datos |
| `app/Modules/Shared/` | Protecciones comunes (no borrar, auditoría) |
| `resources/js/pages/<Modulo>/` | Las pantallas (React) |
| `resources/js/components/sigi/` | Botones, tablas y piezas visuales compartidas |
| `tests/Feature/<Modulo>/` | Las pruebas automáticas |
| `scripts/` | Instaladores, actualizadores y empaquetador |

### 4.3 Tecnologías que usarás

| Tecnología | Para qué se usa aquí | Dónde aprender lo básico |
|---|---|---|
| **Git y GitHub** | Versiones y trabajo en equipo | docs.github.com/es |
| **PHP 8.4 + Laravel 12** | Toda la lógica y la base de datos | laravel.com/docs |
| **PostgreSQL 16** | Base de datos | postgresql.org/docs |
| **React 19 + TypeScript** | Las pantallas | react.dev |
| **Inertia.js 2** | Une Laravel con React | inertiajs.com |
| **Tailwind CSS 4** | Estilos | tailwindcss.com |
| **Pest** | Pruebas automáticas | pestphp.com |

> **No instales paquetes nuevos** (Composer o npm) sin aprobación de la persona responsable.

## Parte 5. Hacer un cambio, paso a paso

### Paso 1. Entender el pedido

Anota qué se pide, quién lo pidió, a qué cargo afecta y qué datos toca. Si una regla no está clara, **pregunta antes de programar**.

### Paso 2. Traer lo último y crear tu rama

En la terminal de VS Code (Git Bash):

```
git checkout main
git pull
git checkout -b mejora/nombre-corto
```

**Cómo nombrar la rama:**

- `correccion/...` para arreglar algo (ej. `correccion/total-deudores`)
- `mejora/...` para mejorar algo que existe (ej. `mejora/filtro-por-grado`)
- `modulo/...` para un módulo nuevo (ej. `modulo/biblioteca`)

Solo minúsculas, sin tildes ni espacios (usa guiones).

### Paso 3. Programar respetando las reglas

1. **Nunca se borran datos.** Lo que ya no sirve se desactiva (`activo = false`), se da de baja o se anula con motivo. No quites las protecciones de `Shared`.
2. **Las migraciones ya publicadas no se tocan.** Para cambiar una tabla, crea una migración nueva:
   ```
   php artisan make:migration agregar_columna_x --path=app/Modules/<Modulo>/Database/Migrations
   ```
3. **Cada módulo usa solo sus tablas** (SIGI). Si necesita algo de otro módulo, usa su contrato (`Contracts/`) o un evento. Nada de `JOIN` ni modelos de otro módulo.
4. **La lógica va en un `Service`**, uno por caso de uso. El controlador solo lo llama.
5. **Permisos por cargo** (SIGI): en `Permisos::MATRIZ` y Policies, nunca con `if ($usuario->hasRole(...))`.
6. **Cada caso nuevo lleva su prueba** en `tests/Feature/<Modulo>/`.
7. **Las pantallas usan** los componentes de `resources/js/components/sigi/` y respetan `docs/SISTEMA_DISENO.md`.
8. **Si cambias una regla, una tabla o una conexión**, actualiza `AGENTS.md` y `docs/` en el mismo cambio.

### Paso 4. Probar

Las tres órdenes deben terminar sin errores:

```
php artisan test
npm run verificar
vendor/bin/pint
```

Además, **pruébalo tú en el navegador**, con cada cargo que corresponda (SIGI: cambia de cargo en el menú lateral) y con un año cerrado si aplica.

### Paso 5. Guardar el cambio (commit)

En VS Code, pestaña **Control de código fuente** (icono de ramas, a la izquierda):

1. Revisa la lista de archivos cambiados. **Si aparece `.env`, un `.dump`, un Excel o un PDF con datos, no lo incluyas.**
2. Escribe un mensaje que diga **qué** cambiaste, en una línea. Ej.: `Deudores: filtro por grado y sección`.
3. Clic en **Confirmar** (*Commit*).

O desde la terminal: `git add -A` y luego `git commit -m "Deudores: filtro por grado y sección"`.

### Paso 6. Subir y pedir revisión (Pull Request)

```
git push -u origin mejora/nombre-corto
```

En GitHub aparecerá el botón **Compare & pull request**. En la descripción escribe:

- **Qué se pidió** y quién lo pidió.
- **Qué cambiaste** (pantallas, reglas, tablas).
- **Cómo lo probaste.**
- **Si cambia la base de datos** (migraciones nuevas) y si afecta datos existentes.

GitHub vuelve a correr las pruebas solo. **Si salen en rojo, no se une.** La persona responsable revisa y une (*Merge*).

### Paso 7. Publicar la versión

Cuando uno o varios cambios están unidos y probados: GitHub → **Releases → Draft a new release**.

- Etiqueta: **`v1.3`**, `v1.4`… para correcciones y mejoras; **`v2.0`** para funciones o módulos nuevos.
- Título: `Versión 1.3`. Descripción: lista corta de lo que cambió.
- **Bienes:** adjunta el ZIP del instalador (Parte 7.2).

## Parte 6. Usar inteligencia artificial (IA)

Puedes usar IA para entender el código y programar más rápido. **Tú eres responsable** de lo que entregas: revísalo y pruébalo siempre.

### 6.1 Qué SÍ y qué NO se le da a una IA

| ✅ Sí | ❌ Nunca |
|---|---|
| El código descargado de GitHub (el "cascarón", sin datos) | El archivo `.env` (contraseñas y claves de Google) |
| `AGENTS.md` y los documentos de `docs/` | Los instaladores con datos o la carpeta `datos/` |
| Mensajes de error (sin datos personales) | Copias de la base (`.dump`, `.sql`) |
| Datos inventados | Excel, PDF o capturas con nombres, DNI o pagos reales |

### 6.2 Cómo darle el proyecto

- **Mejor opción: una IA dentro de Visual Studio Code** (por ejemplo GitHub Copilot, Claude Code, Codex o Cursor) trabajando sobre tu carpeta clonada. Muchas leen `AGENTS.md` solas. Revisa que no tengan acceso a la base real (no lo tienen si sigues esta guía).
- **IA de chat en el navegador** (ChatGPT, Claude, Gemini): sube un ZIP **solo con el código**. Créalo así, desde la terminal:
  ```
  git archive --format=zip -o ../sigi-codigo.zip HEAD
  ```
  Ese ZIP contiene solo lo que está en GitHub: **no incluye** `.env`, ni `vendor/`, ni `node_modules/`, ni datos. **No comprimas la carpeta a mano** (clic derecho → comprimir): se colaría el `.env`.

### 6.3 Cómo pedirle (plantilla)

Copia y completa:

```
Trabajas en el proyecto SIGI (Laravel 12, React 19 con Inertia, PostgreSQL 16).
Antes de proponer código, lee AGENTS.md y docs/ESPECIFICACION_FUNCIONAL.md,
docs/ESQUEMA_BD.md y docs/CONEXIONES.md. Son obligatorios.

Reglas que no puedes romper:
- Nunca borrar datos (ni delete, ni cascadas, ni truncar).
- No modificar migraciones existentes: solo crear nuevas.
- Cada módulo usa solo sus tablas; entre módulos, solo Contracts/ y Events/.
- La lógica va en Services; controladores delgados.
- Toda función nueva lleva su prueba Pest en tests/Feature/<Modulo>/.
- No instalar paquetes nuevos.

Tarea: <describe qué se necesita y para qué cargo>.

Entrégame: la lista de archivos a crear o cambiar, el código completo de cada uno,
las migraciones nuevas (si hacen falta) y las pruebas. Si la tarea contradice
AGENTS.md, avísame antes de escribir código.
```

**Después:** copia el código a tu proyecto, corre las pruebas (Parte 5, paso 4) y pruébalo en el navegador. Si algo no entiendes, pídele a la IA que te lo explique antes de usarlo.

## Parte 7. Llevar tu cambio al colegio (¿y el instalador?)

El **instalador con datos** se usó **una sola vez**, para la primera instalación (diciembre de 2026). Desde entonces los datos reales viven en el servidor (SIGI) o en la PC del encargado (Bienes). **Para llevar una versión nueva no se usa ese instalador: se usa el actualizador**, que cambia solo el programa y nunca los datos.

### 7.1 SIGI (lo hace quien tenga acceso al servidor)

1. **Probar primero en una máquina virtual** (VirtualBox con Ubuntu Server 24.04): instalar ahí la versión que está en uso, agregar algunos datos de prueba y actualizar a la nueva. Si algo falla, se corrige antes de tocar el servidor real.
2. **Avisar** al personal y actualizar **fuera del horario de uso** (son unos minutos).
3. **Entrar al servidor** desde Windows: abrir **PowerShell** (viene con Windows) y escribir `ssh usuario@IP-del-servidor` (usuario, IP y contraseña los da quien administra el servidor).
4. **Descargar la versión y ejecutar el actualizador** (el actualizador es el archivo `scripts/actualizar-servidor.sh`, que viene **dentro** de cada versión; no es un programa aparte). Cambia `1.4` por la versión:
   ```
   cd /tmp
   wget -O sigi-nuevo.tar.gz https://github.com/sigipolitecnico-sketch/sigi/archive/refs/tags/v1.4.tar.gz
   tar -xzf sigi-nuevo.tar.gz && cd sigi-1.4
   sudo bash scripts/actualizar-servidor.sh /var/www/sigi
   ```
5. (Ese mismo procedimiento, explicado para personal no técnico, está en el **Manual de instalación de SIGI**, sección 6.)
6. El actualizador:
   - pone SIGI en mantenimiento unos minutos;
   - **guarda una copia de la base** en `/var/backups/sigi/antes-de-actualizar.dump`;
   - cambia el programa, aplica las migraciones nuevas y vuelve a encender SIGI;
   - al final muestra el **diagnóstico**: todo debe salir con ✔.
7. Revisar en el navegador las pantallas principales.
8. Borrar lo descargado: `cd /tmp && rm -rf sigi-1.4 sigi-nuevo.tar.gz`.

**Si algo salió mal:** el programa anterior quedó en `/var/www/sigi-anterior`. Las instrucciones para volver atrás están al inicio de `scripts/actualizar-servidor.sh`. Restaurar la copia de la base **pierde lo registrado después de actualizar**: solo se hace si la base quedó dañada.

### 7.2 Bienes Patrimoniales

1. **En tu PC**, con tu cambio ya unido a `main`, arma el instalador (sin datos) desde Git Bash:
   ```
   cd /c/Proyectos/bienes-patrimoniales
   source ../sigi-runtime/env.sh
   bash scripts/empaquetar.sh
   ```
   Se crea `C:\Proyectos\BienesPatrimoniales-entrega\BienesPatrimoniales-Windows.zip` (unos 100 MB). **No tiene datos**: puedes adjuntarlo a la *Release* en GitHub.
2. **En la PC del encargado del inventario:**
   - Descomprimir el ZIP en **otra carpeta** (por ejemplo *Descargas*).
   - Doble clic en **ACTUALIZAR BIENES** de esa carpeta y presionar Enter.
   - Guarda una copia de la base (`runtime\pgdata-antes-de-actualizar`), cambia solo el programa y conserva el inventario.
3. **Nunca** borrar `C:\BienesPatrimoniales` ni usar INSTALAR encima.

### 7.3 Si hay que mudar SIGI a otro servidor

Solo con autorización de la Dirección:

1. En el servidor **actual**: `sudo bash /var/www/sigi/scripts/exportar-datos-servidor.sh`. Crea un archivo `sigi-datos-....tar.gz` **confidencial** (base, claves y archivos).
2. Pasar ese archivo al servidor nuevo con `scp` desde PowerShell (`scp archivo usuario@IP:`), como en el Manual de instalación, sección 4, paso 3.
3. En el servidor **nuevo**: descomprimir la última versión de GitHub en `/var/www/sigi`, luego `tar -xzf sigi-datos-....tar.gz -C /var/www/sigi` y `sudo bash scripts/instalar-produccion.sh`.
4. Revisar el diagnóstico y **borrar el archivo de datos en ambos servidores**.

## Parte 8. Casos especiales

### 8.1 Agregar o corregir una función

Se **agrega**, no se reescribe lo que funciona: un `Service` nuevo, un `Controller` delgado, un `FormRequest` para validar, la ruta en `Routes/web.php` del módulo, la pantalla en `resources/js/pages/<Modulo>/` y su prueba.

- **Permisos nuevos** (SIGI): en `Permisos::MATRIZ` y con una **migración nueva** en `Administracion` que los aplique (ejemplo: `2026_12_12_000103_permiso_devolver_pagos.php`).
- **Datos nuevos:** migración nueva. Las columnas nuevas en tablas con datos deben ser opcionales o tener valor por defecto.
- **Prueba** lo que debe permitir y lo que **no** (por ejemplo, que otro cargo no pueda hacerlo).

### 8.2 Crear un módulo nuevo (ejemplo: Biblioteca en SIGI)

1. Copia la estructura de un módulo existente en `app/Modules/Biblioteca/` (`Database/Migrations`, `Models`, `Services`, `Http/Controllers`, `Http/Requests`, `Policies`, `Contracts`, `Events`, `Routes/web.php`, `Providers/BibliotecaServiceProvider.php`).
2. El *Provider* extiende `ModuloServiceProvider`. Regístralo en `bootstrap/providers.php`.
3. Sus tablas son **solo suyas**: anótalas en `docs/ESQUEMA_BD.md`; usa `$table->auditoria()` y `ProtegeBorrado::en($tabla)` en cada una.
4. Si necesita alumnos u otros datos de otro módulo, pide un **contrato** al módulo dueño y anótalo en `docs/CONEXIONES.md`.
5. Cargo y permisos (SIGI): `Permisos::MATRIZ` + migración nueva. El menú está en `resources/js/components/sigi/SigiSidebar.tsx`.
6. Pantallas en `resources/js/pages/Biblioteca/`, pruebas en `tests/Feature/Biblioteca/`.
7. Documenta el módulo en `AGENTS.md` y `docs/ESPECIFICACION_FUNCIONAL.md`. Sale como **v2.0**.

### 8.3 Modificar o quitar un módulo entero

Es el cambio más riesgoso:

1. Revisa en `docs/CONEXIONES.md` **quién depende** del módulo. Si cambias un contrato, otros módulos se rompen: mejor agrega un método nuevo y deja el anterior.
2. **Los datos se conservan.** Si una función se retira, su tabla se queda (sin uso) si tiene filas. Solo una tabla vacía se puede eliminar, y con migración nueva.
3. **No cambies el significado** de una columna que ya tiene datos: crea una columna nueva.
4. Para quitar pantallas o cargos: retira rutas y menú, y los permisos con una migración. Los cargos se cierran en el historial, no se borran.
5. Todas las pruebas de **todos** los módulos deben seguir en verde.
6. Prueba la actualización completa en la máquina virtual (Parte 7.1) antes del servidor real.

### 8.4 Corregir muchos datos a la vez

No se corrige con SQL directo en la base real. Se hace un **comando de Artisan** o una pantalla que use los mismos `Services` del sistema (así se respetan las reglas y queda auditoría), con **vista previa** antes de guardar, probado primero con datos de prueba.

## Parte 9. Seguridad: lista de control

Antes de cada commit y cada entrega, revisa:

- No hay `.env`, `.dump`, `.sql`, Excel ni PDF con datos en los archivos a subir.
- No usé datos reales para programar ni para darle a una IA.
- No borré datos ni quité protecciones.
- No modifiqué migraciones existentes.
- Las pruebas salen en verde.
- Documenté en `AGENTS.md` y `docs/` lo que cambió.

Al terminar tus prácticas: borra de tu PC cualquier archivo con datos del colegio y pide que te quiten el acceso al repositorio y al servidor. Más detalles en **Protección de datos** (`docs/manuales/03-PROTECCION-DE-DATOS.md`).

## Parte 10. Problemas frecuentes

| Problema | Qué hacer |
|---|---|
| `php: command not found` en la terminal | Escribe `source ../sigi-runtime/env.sh` |
| "Connection refused" o "puerto 5433" | La base de prueba está apagada: abre `scripts\windows\iniciar-sigi.bat` (o `iniciar-bienes.bat`) |
| Las pantallas no muestran mis cambios | Abre otra terminal con `npm run dev` |
| `npm run verificar` marca formato | Ejecuta `npx prettier --write resources/` |
| `vendor/bin/pint --test` falla | Ejecuta `vendor/bin/pint` (ordena el código solo) |
| Git dice que hay conflictos | Pide ayuda a la persona responsable antes de forzar nada; nunca uses `git push --force` en `main` |
| Una prueba falla y no sé por qué | Lee el mensaje completo; corre solo esa prueba con `php artisan test --filter=nombre` |

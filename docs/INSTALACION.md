# Instalación y actualización de SIGI

> ⚠️ **SIGI no hace copias de seguridad.** Si se daña el disco del servidor, **se pierden todos los datos**.
> Se recomienda que el proveedor del servidor tenga activadas sus "instantáneas" (snapshots) automáticas.

Hay dos situaciones distintas:

| Situación | Qué se usa | ¿Trae datos? |
|---|---|---|
| **Poner SIGI en el servidor del colegio** | Paquete de entrega `SIGI-Servidor.tar.gz` | **Sí**: alumnos, pagos, usuarios y conexión a Google Drive |
| Plan B: usar SIGI en una PC con Windows | Paquete `SIGI-Windows.zip` | **Sí**, los mismos datos |
| Practicante que quiere programar o probar | Código de **GitHub** | **No** (sistema vacío o con datos de demostración) |

Los paquetes de entrega **nunca** se suben a GitHub: tienen datos personales y contraseñas.
Se arman con `bash scripts/empaquetar.sh` (ver al final).

---

## 1. Servidor nuevo (con los datos del colegio)

**Requisitos del servidor**
- **Ubuntu 22.04 o 24.04** de 64 bits, procesador Intel/AMD (si el proveedor ofrece varios sistemas,
  elegir *Ubuntu 24.04 LTS*). Puede ser un servidor nuevo o uno que ya tenga Moodle u otros sistemas.
- 2 GB de RAM, 2 núcleos y **20 GB libres** de disco. Acceso con un usuario que tenga `sudo`.
- Internet (para instalar PHP, PostgreSQL y Nginx, y para Google Drive).

**Pasos**
1. Copiar `SIGI-Servidor.tar.gz` al servidor desde PowerShell de Windows: `scp C:\Entrega\SIGI-Servidor.tar.gz usuario@IP:`
2. En el servidor:
   ```bash
   sudo mkdir -p /var/www && sudo tar -xzf SIGI-Servidor.tar.gz -C /var/www
   sudo mv /var/www/SIGI-Servidor /var/www/sigi
   cd /var/www/sigi
   sudo bash scripts/instalar-produccion.sh
   ```
   - Sin más opciones, SIGI queda en `http://IP-DEL-SERVIDOR`.
   - **Si el servidor ya tiene otros sistemas** (Moodle u otros sitios en Nginx, o Apache en el
     puerto 80), el instalador lo detecta y publica SIGI en **su propio puerto** (`8085` o el siguiente
     libre): `http://IP-DEL-SERVIDOR:8085`. No toca los otros sitios, su PHP ni su base de datos.
     Se puede forzar con `--puerto 8090`. Si hay firewall, abrir ese puerto (`sudo ufw allow 8085/tcp`).
   - Si el colegio tiene un dominio que **ya apunta** a la IP del servidor (registro DNS tipo A):
     `sudo bash scripts/instalar-produccion.sh --dominio sigi.colegio.edu.pe` → activa **https** solo.
3. Al final aparece el **Diagnóstico**: todo debe salir con ✔, en especial
   `Google Drive  conectado · cuenta ...`. Se entra con los **mismos usuarios y contraseñas de siempre**.
4. Borrar el `.tar.gz` del servidor (tiene datos personales).

**Qué instala** (sin tocar otros sistemas que hubiera en el servidor): PHP 8.4-FPM con su propio
socket, PostgreSQL 16 (base `sigi_produccion`; si ya hay un PostgreSQL 16+ lo reutiliza, y si hay uno
más antiguo instala el 16 al lado, en otro puerto), Nginx (solo `sigi.conf`), la cola de trabajos como
servicio `sigi-queue` (sube los vouchers a Drive) y el cron de tareas programadas.
Se puede ejecutar otra vez sin romper nada: si la base ya tiene datos, **no** la vuelve a restaurar.

## 2. Plan B: una PC con Windows (con los datos)

1. Descomprimir `SIGI-Windows.zip` en `C:\` (queda `C:\SIGI`; evitar carpetas con tildes).
2. Doble clic en **INSTALAR SIGI.bat**. Restaura los datos del colegio y la conexión a Drive.
3. En el escritorio quedan **SIGI - Iniciar** y **SIGI - Detener**. Solo funciona en esa PC.

No necesita internet para instalarse (sí para Google Drive) ni permisos de administrador.

## 3. Actualizar el servidor a una versión nueva (sin perder datos)

Cuando un practicante publique una versión nueva en GitHub (por ejemplo `v2.0`):
1. Descargar el ZIP de esa versión (GitHub → *Releases* → *Source code (zip)*) y descomprimirlo en el
   servidor, por ejemplo en `/tmp/sigi-nuevo`.
2. Ejecutar **desde la carpeta nueva**:
   ```bash
   cd /tmp/sigi-nuevo && sudo bash scripts/actualizar-servidor.sh /var/www/sigi
   ```
   Antes de cambiar nada guarda **una copia de la base** en `/var/backups/sigi/antes-de-actualizar.dump`
   (una sola; se reemplaza en cada actualización). Conserva `.env` (claves y Drive) y `storage/` (archivos),
   aplica las migraciones nuevas (nunca borran datos) y deja la versión anterior en `/var/www/sigi-anterior`
   por si hay que volver atrás (instrucciones al inicio de `scripts/actualizar-servidor.sh`). Si la versión
   viene de GitHub sin compilar, instala Node.js y compila la interfaz sola.

## 3b. Mudar SIGI a otro servidor (con sus datos)

1. En el servidor **actual**: `sudo bash /var/www/sigi/scripts/exportar-datos-servidor.sh`. Crea
   `/root/sigi-datos-AAAAMMDD-HHMM.tar.gz` con `datos/` (copia de la base, `APP_KEY` y claves de Drive, y
   archivos del servidor). **Confidencial.**
2. Copiarlo al servidor nuevo con `scp` (desde PowerShell o desde el servidor actual).
3. En el servidor **nuevo**, con la última versión de GitHub descomprimida en `/var/www/sigi`:
   ```bash
   sudo tar -xzf sigi-datos-*.tar.gz -C /var/www/sigi      # crea /var/www/sigi/datos
   cd /var/www/sigi && sudo bash scripts/instalar-produccion.sh
   ```
   El instalador restaura la base, las claves y los archivos (igual que con el paquete de entrega).
4. Revisar el diagnóstico y borrar el `.tar.gz` y la carpeta `datos/` en **ambos** servidores.

## 4. Google Drive (vouchers y constancias)

- Las credenciales están en `.env` (`GOOGLE_DRIVE_CLIENT_ID`, `GOOGLE_DRIVE_CLIENT_SECRET`,
  `GOOGLE_DRIVE_REFRESH_TOKEN`). La cuenta en uso es la institucional que muestra el diagnóstico.
- Si el diagnóstico dice **"Google rechazó las credenciales (invalid_grant)"**, hay que generar un nuevo
  *refresh token* con la cuenta del colegio (Google Cloud → proyecto de SIGI → credenciales OAuth;
  la pantalla de consentimiento debe estar en **Producción** o ser **Interna**, porque en modo *Prueba*
  Google lo vence a los 7 días). Pegarlo en `.env` y ejecutar
  `php artisan config:clear && php artisan optimize`.
- Mientras Drive no funcione, los vouchers **no se pierden**: quedan en el servidor y se reintentan
  solos cada hora (`sigi:reintentar-evidencias`).

## 5. Protecciones contra el llenado del disco

- Logs de Laravel: un archivo por día, se guardan 7 días; logrotate con tope de 50 MB por archivo.
- Registro del sistema (journald) limitado a 500 MB.
- La cola reintenta con espera (30 s) en vez de en bucle; los trabajos fallidos se borran a los 7 días.
- Los archivos temporales de vouchers se borran al subir a Drive.
- `node_modules` no existe en el servidor (la interfaz viene compilada).
- `php artisan sigi:diagnostico` muestra el espacio libre y avisa si quedan menos de 2 GB.

## 6. Armar los paquetes de entrega (quien tenga los datos)

En la PC donde está SIGI con los datos, con la base encendida y todo en commit:
```bash
bash scripts/empaquetar.sh            # deja SIGI-Servidor.tar.gz y SIGI-Windows.zip en ../SIGI-entrega
```

## 7. Año escolar nuevo

No hay que digitar talleres ni grados (son fijos), y las secciones A–G se crean solas al planificar el
año en **Administración → Años y Estructura**. Lo que sí se registra cada año: **módulos formativos** y
**conceptos de pago**. Los alumnos se cargan con la pantalla *Importar estudiantes* (reportes SIAGIE) o con
`php artisan sigi:carga-inicial CARPETA --anio=2027` (es seguro repetirlo: no duplica alumnos).

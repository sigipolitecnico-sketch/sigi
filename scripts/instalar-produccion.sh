#!/usr/bin/env bash
# =============================================================================
#  SIGI - Instalador de produccion en 1 comando (Ubuntu 22.04 / 24.04)
#  I.E. Politecnico Rafael Santiago Loayza Guevara
#
#  Uso (desde la carpeta del proyecto, por ejemplo /var/www/sigi):
#     sudo bash scripts/instalar-produccion.sh                       (por la IP del servidor, http)
#     sudo bash scripts/instalar-produccion.sh --dominio sigi.colegio.edu.pe   (con https)
#
#  Si existe la carpeta datos/ con sigi.dump (paquete de entrega con los datos del colegio),
#  RESTAURA esa base, los archivos y las credenciales de Google Drive. Si no existe
#  (proyecto descargado de GitHub), instala SIGI vacio.
#
#  Opciones:
#     --dominio  DOMINIO      Dominio publico de SIGI (opcional; sin el se usa la IP y http)
#     --puerto   PUERTO       Publicar SIGI en un puerto propio (ej. 8085) sin tocar la pagina
#                             principal del servidor. Se elige SOLO si el servidor ya tiene otros
#                             sitios (Moodle, etc.) o si Apache ocupa el puerto 80.
#     --datos    CARPETA      Carpeta con sigi.dump, secretos.env y archivos/ (por defecto: ./datos)
#     --ruta     RUTA         Carpeta del proyecto (por defecto: carpeta actual)
#     --usuario  USUARIO      Usuario Linux duenio de los archivos (por defecto: quien ejecuta sudo)
#     --db-clave CLAVE        Clave de PostgreSQL para sigi_prod (si se omite, se genera una segura)
#     --sin-https             No ejecutar certbot (util si el DNS aun no apunta al servidor)
#     --carga-inicial CARPETA Carpeta con los .xlsx del SIAGIE (uno por seccion): crea el anio
#                             escolar, secciones, talleres, modulos y matricula a los alumnos
#     --anio ANIO             Anio escolar de la carga inicial (por defecto 2026)
#
#  Es IDEMPOTENTE: se puede volver a ejecutar sin romper nada ni borrar datos.
#  CONVIVE con otros sistemas (Moodle u otros, con Apache o Nginx, PHP 8.x y MariaDB/MySQL):
#   - NO cambia el "php" global del sistema; usa PHP 8.4-FPM con un socket propio.
#   - NO toca la configuracion de otros sitios. Si ya hay otros sitios o Apache en el puerto 80,
#     SIGI se publica en su propio puerto (8085 o el siguiente libre).
#   - Usa un cluster PostgreSQL 16+ (si ya existe uno, lo reutiliza con su puerto; si hay uno
#     antiguo, instala el 16 al lado sin tocarlo). No usa MariaDB/MySQL.
#   - No modifica el firewall: si existe, hay que abrir el puerto que indique al final.
#
#  Blindaje anti llenado de disco (incidente de 80 GB):
#   - Logs de Laravel en canal "daily" con 7 dias + logrotate con tope duro de 50 MB.
#   - Cola con reintentos espaciados (--backoff=30, RestartSec=15) para evitar bucles.
#   - SIGI NO hace respaldos de la base de datos: si falla el disco se pierden los datos.
#   - node_modules se elimina despues de compilar (ahorra ~500 MB).
#   - journald del servicio limitado.
# =============================================================================
set -euo pipefail

DOMINIO=""
RUTA="$(pwd)"
USUARIO_APP="${SUDO_USER:-$(whoami)}"
DB_CLAVE=""
CON_HTTPS=1
CARGA_INICIAL=""
ANIO_CARGA="2026"
DATOS=""
PUERTO=""
DB_NOMBRE="sigi_produccion"
DB_USUARIO="sigi_prod"
PHP_BIN="/usr/bin/php8.4"

while [[ $# -gt 0 ]]; do
    case "$1" in
        --dominio)   DOMINIO="$2"; shift 2 ;;
        --ruta)      RUTA="$2"; shift 2 ;;
        --usuario)   USUARIO_APP="$2"; shift 2 ;;
        --db-clave)  DB_CLAVE="$2"; shift 2 ;;
        --sin-https) CON_HTTPS=0; shift ;;
        --carga-inicial) CARGA_INICIAL="$2"; shift 2 ;;
        --anio)      ANIO_CARGA="$2"; shift 2 ;;
        --datos)     DATOS="$2"; shift 2 ;;
        --puerto)    PUERTO="$2"; shift 2 ;;
        *) echo "Opcion desconocida: $1"; exit 1 ;;
    esac
done

paso() { echo; echo "==> $*"; }
falla() { echo "ERROR: $*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || falla "Ejecute con sudo."
[[ -f "$RUTA/artisan" ]] || falla "No se encontro 'artisan' en $RUTA. Ejecute desde la carpeta del proyecto o use --ruta."
RUTA="$(cd "$RUTA" && pwd)"
# PHP-FPM no puede correr como root: si se ejecuta directamente como root se usa www-data
[[ "$USUARIO_APP" == "root" ]] && USUARIO_APP="www-data"
id "$USUARIO_APP" >/dev/null 2>&1 || falla "El usuario Linux '$USUARIO_APP' no existe."
command -v ss >/dev/null 2>&1 || falla "Falta el comando ss (paquete iproute2)."
grep -qi ubuntu /etc/os-release 2>/dev/null || echo "AVISO: este instalador esta probado para Ubuntu 22.04/24.04."

# --- Convivencia con otros sistemas del servidor ------------------------------
puerto_ocupado() { ss -ltnH "( sport = :$1 )" 2>/dev/null | grep -q .; }
# OJO con "set -e" + pipefail: si no hay nada en el puerto 80 (servidor nuevo) grep no encuentra
# nada y devuelve 1; sin el "|| true" el instalador se cerraba en silencio.
procesos_en_80() { { ss -ltnpH "( sport = :80 )" 2>/dev/null | grep -oE 'users:\(\("[^"]+"' | sed -E 's/users:\(\("//; s/"$//' | sort -u | tr '\n' ' '; } || true; }
# Sitios de Nginx que NO son de SIGI ni la pagina de bienvenida de fabrica
otros_sitios_nginx() {
    local f
    for f in /etc/nginx/sites-enabled/* /etc/nginx/conf.d/*.conf; do
        [[ -e "$f" ]] || continue
        [[ "$(basename "$f")" == "sigi.conf" ]] && continue
        if [[ "$(basename "$f")" == "default" ]] && grep -q "root /var/www/html" "$f" \
            && ! grep -q "proxy_pass\|fastcgi_pass" <(grep -v '^\s*#' "$f"); then
            continue   # bienvenida de Nginx, sin ningun sistema detras
        fi
        echo "$f"
    done
    return 0
}
NGINX_NUEVO=0; command -v nginx >/dev/null 2>&1 || NGINX_NUEVO=1
EN_80="$(procesos_en_80)"
OTROS_NGINX="$(otros_sitios_nginx | tr '\n' ' ')"
APACHE_EN_80=0; [[ -n "$EN_80" && "$EN_80" != *nginx* ]] && APACHE_EN_80=1

# Reinstalacion: si SIGI ya estaba en un puerto propio, se mantiene
if [[ -z "$PUERTO" && -f /etc/nginx/sites-available/sigi.conf ]]; then
    PREVIO="$(grep -oE '^\s*listen ([0-9]+)' /etc/nginx/sites-available/sigi.conf | head -1 | grep -oE '[0-9]+' || true)"
    [[ -n "$PREVIO" && "$PREVIO" != "80" ]] && PUERTO="$PREVIO"
fi
if [[ -z "$PUERTO" ]] && { [[ $APACHE_EN_80 -eq 1 ]] || { [[ -z "$DOMINIO" ]] && [[ -n "$OTROS_NGINX" ]]; }; }; then
    PUERTO=8085
    while puerto_ocupado "$PUERTO"; do PUERTO=$((PUERTO + 1)); done
    echo "Este servidor ya tiene otros sistemas (${EN_80:-}${OTROS_NGINX:-}): SIGI usara su propio puerto ${PUERTO}"
    echo "y NO tocara la pagina principal ni la configuracion de los demas."
fi
if [[ -n "$PUERTO" ]]; then
    [[ "$PUERTO" =~ ^[0-9]+$ ]] || falla "Puerto invalido: $PUERTO"
    CON_HTTPS=0
fi

if [[ -z "$DOMINIO" ]]; then
    IP_SERVIDOR="$(hostname -I 2>/dev/null | awk '{print $1}')"
    [[ -n "$IP_SERVIDOR" ]] || falla "No se pudo detectar la IP del servidor; use --dominio."
    CON_HTTPS=0
    URL_SIGI="http://${IP_SERVIDOR}${PUERTO:+:$PUERTO}"
    SERVER_NAME="_"
else
    URL_SIGI="https://${DOMINIO}"
    [[ $CON_HTTPS -eq 1 ]] || URL_SIGI="http://${DOMINIO}${PUERTO:+:$PUERTO}"
    SERVER_NAME="${DOMINIO}"
fi

[[ -z "$DATOS" && -f "$RUTA/datos/sigi.dump" ]] && DATOS="$RUTA/datos"
if [[ -n "$DATOS" ]]; then
    [[ -f "$DATOS/sigi.dump" ]] || falla "No se encontro $DATOS/sigi.dump"
    echo "Se restauraran los datos del colegio desde: $DATOS"
fi

CODENAME="$(lsb_release -cs 2>/dev/null || echo jammy)"

# -----------------------------------------------------------------------------
paso "1/10 Paquetes base"
export DEBIAN_FRONTEND=noninteractive
apt-get update -y
apt-get install -y software-properties-common curl gnupg2 ca-certificates lsb-release acl unzip git logrotate
if [[ $NGINX_NUEVO -eq 1 && $APACHE_EN_80 -eq 1 ]]; then
    # Apache ya usa el puerto 80: se instala Nginx SIN arrancarlo y sin su sitio de bienvenida
    printf '#!/bin/sh\nexit 101\n' > /usr/sbin/policy-rc.d; chmod +x /usr/sbin/policy-rc.d
    apt-get install -y nginx || { rm -f /usr/sbin/policy-rc.d; falla "No se pudo instalar Nginx"; }
    rm -f /usr/sbin/policy-rc.d /etc/nginx/sites-enabled/default
else
    apt-get install -y nginx
fi

# -----------------------------------------------------------------------------
paso "2/10 PHP 8.4-FPM en carril paralelo (sin cambiar el php global)"
PHP_GLOBAL_ANTES="$(readlink -f /usr/bin/php 2>/dev/null || true)"
# Si el sistema no trae PHP 8.4, se agrega el repositorio de Ondrej Sury (packages.sury.org),
# el mismo autor del ppa:ondrej/php. Tiene paquetes para Ubuntu (jammy, noble) y Debian.
if ! apt-cache show php8.4-fpm >/dev/null 2>&1; then
    curl -fsSLo /tmp/debsuryorg-archive-keyring.deb https://packages.sury.org/debsuryorg-archive-keyring.deb
    dpkg -i /tmp/debsuryorg-archive-keyring.deb && rm -f /tmp/debsuryorg-archive-keyring.deb
    . /etc/os-release
    cat > /etc/apt/sources.list.d/php.sources <<EOF
Types: deb
URIs: https://packages.sury.org/php/
Suites: ${VERSION_CODENAME}
Components: main
Signed-By: /usr/share/keyrings/debsuryorg-archive-keyring.gpg
EOF
    apt-get update -y
fi
apt-get install -y --no-install-recommends php8.4-fpm php8.4-cli php8.4-opcache php8.4-readline php8.4-pgsql php8.4-gd php8.4-mbstring \
    php8.4-xml php8.4-zip php8.4-curl php8.4-bcmath php8.4-intl
# Si existia otra version global (ej. 8.1 para Moodle) se restaura tal cual estaba
if [[ -n "$PHP_GLOBAL_ANTES" && -x "$PHP_GLOBAL_ANTES" && "$PHP_GLOBAL_ANTES" != "$(readlink -f /usr/bin/php)" ]]; then
    update-alternatives --set php "$PHP_GLOBAL_ANTES" || true
fi

# Pool FPM exclusivo para SIGI (socket propio)
cat > /etc/php/8.4/fpm/pool.d/sigi.conf <<EOF
[sigi]
user = ${USUARIO_APP}
group = www-data
listen = /run/php/php8.4-fpm-sigi.sock
listen.owner = www-data
listen.group = www-data
pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3
pm.max_requests = 500
php_admin_value[upload_max_filesize] = 30M
php_admin_value[post_max_size] = 32M
; margen para reportes grandes (los PDF de listas ya usan poca memoria)
php_admin_value[memory_limit] = 1024M
php_admin_value[error_log] = /var/log/php8.4-fpm-sigi.log
EOF
systemctl enable php8.4-fpm
systemctl restart php8.4-fpm

# -----------------------------------------------------------------------------
paso "3/10 PostgreSQL 16"
# Puerto del primer cluster PostgreSQL 16 o mayor (si hay uno antiguo, no se usa ni se toca)
puerto_pg() { pg_lsclusters -h 2>/dev/null | awk '$1+0 >= 16 {print $3; exit}'; }
if [[ -z "$(puerto_pg)" ]]; then
    PG_DISTRO="$(apt-cache policy postgresql 2>/dev/null | awk '/Candidate:/ {print $2}' | grep -oE '^[0-9]+' || true)"
    if apt-cache show postgresql-16 >/dev/null 2>&1; then
        PGV=16                                   # Ubuntu 24.04 lo trae
    elif [[ -n "$PG_DISTRO" && "$PG_DISTRO" -ge 16 ]]; then
        PGV="$PG_DISTRO"                         # sistemas mas nuevos traen una version mayor
    else
        curl -fsSL https://www.postgresql.org/media/keys/ACCC4CF8.asc | gpg --dearmor --yes -o /usr/share/keyrings/postgresql.gpg
        echo "deb [signed-by=/usr/share/keyrings/postgresql.gpg] http://apt.postgresql.org/pub/repos/apt ${CODENAME}-pgdg main" \
            > /etc/apt/sources.list.d/pgdg.list
        apt-get update -y
        PGV=16
    fi
    apt-get install -y "postgresql-${PGV}" "postgresql-client-${PGV}"
    # Si ya habia otro PostgreSQL (de otro sistema), Debian/Ubuntu NO crea el cluster nuevo solo:
    # se crea al lado, en el siguiente puerto libre, sin tocar el existente.
    [[ -n "$(puerto_pg)" ]] || pg_createcluster "$PGV" main --start
fi
systemctl enable --now postgresql
PG_PORT="$(puerto_pg)"
[[ -n "$PG_PORT" ]] || falla "No se encontro un PostgreSQL 16 o mayor despues de instalarlo."
PG_VER="$(pg_lsclusters -h | awk -v p="$PG_PORT" '$3 == p {print $1" "$2; exit}')"
pg_ctlcluster $PG_VER start 2>/dev/null || true
echo "PostgreSQL ${PG_VER} en el puerto ${PG_PORT}"

if [[ -z "$DB_CLAVE" ]]; then
    if [[ -f "$RUTA/.env" ]] && grep -q '^DB_PASSWORD=.\+' "$RUTA/.env"; then
        DB_CLAVE="$(grep '^DB_PASSWORD=' "$RUTA/.env" | cut -d= -f2- | tr -d '"')"
    else
        DB_CLAVE="$(openssl rand -base64 24 | tr -dc 'A-Za-z0-9' | head -c 28)"
    fi
fi

sudo -u postgres psql -p "${PG_PORT}" -tAc "SELECT 1 FROM pg_roles WHERE rolname='${DB_USUARIO}'" | grep -q 1 \
    || sudo -u postgres psql -p "${PG_PORT}" -c "CREATE USER ${DB_USUARIO} WITH PASSWORD '${DB_CLAVE}';"
sudo -u postgres psql -p "${PG_PORT}" -c "ALTER USER ${DB_USUARIO} WITH PASSWORD '${DB_CLAVE}';" >/dev/null
sudo -u postgres psql -p "${PG_PORT}" -tAc "SELECT 1 FROM pg_database WHERE datname='${DB_NOMBRE}'" | grep -q 1 \
    || sudo -u postgres psql -p "${PG_PORT}" -c "CREATE DATABASE ${DB_NOMBRE} OWNER ${DB_USUARIO};"

# -----------------------------------------------------------------------------
paso "4/10 Node.js (solo si la interfaz no viene compilada)"
if [[ ! -f "$RUTA/public/build/manifest.json" ]] && { ! command -v node >/dev/null 2>&1 || [[ "$(node -v | sed 's/v//' | cut -d. -f1)" -lt 22 ]]; }; then
    curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
    apt-get install -y nodejs
fi

# -----------------------------------------------------------------------------
paso "5/10 Archivo .env de produccion"
cd "$RUTA"
if [[ ! -f .env ]]; then
    cp .env.example .env
fi
fijar_env() {
    local clave="$1" valor="$2"
    if grep -q "^${clave}=" .env; then
        sed -i "s|^${clave}=.*|${clave}=${valor}|" .env
    else
        echo "${clave}=${valor}" >> .env
    fi
}
fijar_env APP_ENV production
fijar_env APP_DEBUG false
fijar_env APP_URL "${URL_SIGI}"
fijar_env DB_CONNECTION pgsql
fijar_env DB_HOST 127.0.0.1
fijar_env DB_PORT "${PG_PORT}"
fijar_env DB_DATABASE "${DB_NOMBRE}"
fijar_env DB_USERNAME "${DB_USUARIO}"
fijar_env DB_PASSWORD "${DB_CLAVE}"
fijar_env LOG_CHANNEL stack
fijar_env LOG_STACK daily
fijar_env LOG_DAILY_DAYS 7
fijar_env LOG_LEVEL warning
fijar_env QUEUE_CONNECTION database

# Datos del colegio: APP_KEY original y credenciales de Google Drive
if [[ -n "$DATOS" && -f "$DATOS/secretos.env" ]]; then
    while IFS= read -r linea || [[ -n "$linea" ]]; do
        linea="${linea%$'\r'}"
        [[ "$linea" =~ ^([A-Z_]+)=(.*)$ ]] || continue
        fijar_env "${BASH_REMATCH[1]}" "${BASH_REMATCH[2]}"
    done < "$DATOS/secretos.env"
fi

# -----------------------------------------------------------------------------
paso "6/10 Dependencias PHP, compilacion y migraciones"
chown -R "${USUARIO_APP}:www-data" "$RUTA"
# www-data no tiene carpeta personal con permiso de escritura: composer y npm usan una temporal
# (sin esto falla al instalar desde el codigo de GitHub, que viene sin vendor/ ni public/build)
CASA_TMP="$(mktemp -d /tmp/sigi-compilar.XXXX)"; chown "$USUARIO_APP" "$CASA_TMP"
como_app() { sudo -u "$USUARIO_APP" env HOME="$CASA_TMP" COMPOSER_HOME="$CASA_TMP/composer" "$@"; }
if [[ ! -f vendor/autoload.php ]]; then
    if [[ ! -f composer.phar ]]; then
        como_app bash -c "curl -fsSL https://getcomposer.org/installer | ${PHP_BIN}"
    fi
    como_app ${PHP_BIN} composer.phar install --no-dev --optimize-autoloader --no-interaction
fi

if [[ ! -f public/build/manifest.json ]]; then
    como_app npm ci --no-audit --no-fund
    como_app npm run build
    rm -rf node_modules   # ahorra espacio: solo se necesita para compilar
fi
rm -rf "$CASA_TMP"

grep -q '^APP_KEY=base64' .env || sudo -u "$USUARIO_APP" ${PHP_BIN} artisan key:generate --force

TABLAS="$(sudo -u postgres psql -p "${PG_PORT}" -d "${DB_NOMBRE}" -tAc "select count(*) from information_schema.tables where table_schema='public'")"
if [[ -n "$DATOS" && "$TABLAS" == "0" ]]; then
    echo "Restaurando la base de datos del colegio..."
    cp "$DATOS/sigi.dump" /tmp/sigi-restaurar.dump && chmod 644 /tmp/sigi-restaurar.dump
    sudo -u postgres pg_restore -p "${PG_PORT}" --no-owner --no-privileges --no-comments --role="${DB_USUARIO}" \
        --exit-on-error -d "${DB_NOMBRE}" /tmp/sigi-restaurar.dump
    rm -f /tmp/sigi-restaurar.dump
    if [[ -d "$DATOS/archivos" ]]; then
        mkdir -p storage/app/private
        cp -rn "$DATOS/archivos/." storage/app/private/
    fi
    sudo -u "$USUARIO_APP" ${PHP_BIN} artisan migrate --force
    RESTAURADO=1
elif [[ -n "$DATOS" ]]; then
    echo "La base ${DB_NOMBRE} ya tiene datos: NO se restaura de nuevo (no se pisa nada)."
    sudo -u "$USUARIO_APP" ${PHP_BIN} artisan migrate --force
    RESTAURADO=1
else
    sudo -u "$USUARIO_APP" ${PHP_BIN} artisan migrate --seed --force
    RESTAURADO=0
fi
sudo -u "$USUARIO_APP" ${PHP_BIN} artisan storage:link || true
if [[ -n "$CARGA_INICIAL" ]]; then
    [[ -d "$CARGA_INICIAL" ]] || falla "No existe la carpeta de carga inicial: $CARGA_INICIAL"
    sudo -u "$USUARIO_APP" ${PHP_BIN} artisan sigi:carga-inicial "$CARGA_INICIAL" --anio="$ANIO_CARGA"
fi
sudo -u "$USUARIO_APP" ${PHP_BIN} artisan optimize

chown -R "${USUARIO_APP}:www-data" storage bootstrap/cache
chmod -R 775 storage bootstrap/cache

# -----------------------------------------------------------------------------
paso "7/10 Nginx (solo sigi.conf, sin tocar otros sitios)"
cat > /etc/nginx/sites-available/sigi.conf <<EOF
server {
    listen ${PUERTO:-80}$( [[ -z "$PUERTO" && "$SERVER_NAME" == "_" ]] && echo " default_server" );
    server_name ${SERVER_NAME};
    root ${RUTA}/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;
    charset utf-8;
    client_max_body_size 30M;

    access_log /var/log/nginx/sigi_access.log;
    error_log  /var/log/nginx/sigi_error.log warn;

    location / {
        try_files \$uri \$uri/ /index.php?\$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php\$ {
        fastcgi_pass unix:/run/php/php8.4-fpm-sigi.sock;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 180;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
EOF
ln -sf /etc/nginx/sites-available/sigi.conf /etc/nginx/sites-enabled/sigi.conf
# Sin dominio ni puerto propio, SIGI responde por la IP: se quita SOLO la pagina de bienvenida
# de fabrica de Nginx (si "default" tuviera otro sistema, ya se habria elegido un puerto propio)
if [[ -z "$PUERTO" && "$SERVER_NAME" == "_" && -e /etc/nginx/sites-enabled/default ]] \
    && [[ -z "$(otros_sitios_nginx)" ]]; then
    rm -f /etc/nginx/sites-enabled/default
fi
nginx -t
systemctl enable nginx
systemctl is-active --quiet nginx && systemctl reload nginx || systemctl start nginx

if [[ $CON_HTTPS -eq 1 ]]; then
    apt-get install -y certbot python3-certbot-nginx
    certbot --nginx -d "${DOMINIO}" --non-interactive --agree-tos --register-unsafely-without-email --redirect \
        || echo "AVISO: certbot fallo (revise que el DNS apunte a este servidor). Puede reintentarse luego."
fi

# -----------------------------------------------------------------------------
paso "8/10 Servicio de cola (subida de vouchers a Google Drive)"
cat > /etc/systemd/system/sigi-queue.service <<EOF
[Unit]
Description=SIGI - Cola de trabajos (vouchers a Google Drive)
After=network.target postgresql.service

[Service]
User=${USUARIO_APP}
Group=www-data
WorkingDirectory=${RUTA}
ExecStart=${PHP_BIN} ${RUTA}/artisan queue:work --sleep=5 --tries=3 --backoff=30 --max-time=3600 --memory=256
Restart=always
RestartSec=15
StandardOutput=null
StandardError=journal
LogRateLimitIntervalSec=60
LogRateLimitBurst=50

[Install]
WantedBy=multi-user.target
EOF
systemctl daemon-reload
systemctl enable sigi-queue
systemctl restart sigi-queue

# Limite global del journal del sistema (evita que journald crezca sin control)
mkdir -p /etc/systemd/journald.conf.d
cat > /etc/systemd/journald.conf.d/sigi-limite.conf <<EOF
[Journal]
SystemMaxUse=500M
EOF
systemctl restart systemd-journald || true

# -----------------------------------------------------------------------------
paso "9/10 Tarea programada (reintentos de vouchers y depuraciones) + logrotate con tope 50 MB"
CRON_LINEA="* * * * * cd ${RUTA} && ${PHP_BIN} artisan schedule:run >> /dev/null 2>&1"
# En un servidor nuevo el usuario no tiene crontab: "crontab -l" y "grep" fallan y, con
# "set -e" + pipefail, cortaban la instalacion. Por eso "|| true".
{ crontab -u "$USUARIO_APP" -l 2>/dev/null | grep -v "artisan schedule:run" || true; echo "$CRON_LINEA"; } | crontab -u "$USUARIO_APP" -

cat > /etc/logrotate.d/sigi <<EOF
${RUTA}/storage/logs/*.log
/var/log/nginx/sigi_*.log
/var/log/php8.4-fpm-sigi.log
{
    daily
    rotate 7
    maxsize 50M
    missingok
    notifempty
    compress
    delaycompress
    copytruncate
    su ${USUARIO_APP} www-data
}
EOF
logrotate -d /etc/logrotate.d/sigi >/dev/null 2>&1 || true

# -----------------------------------------------------------------------------
paso "10/10 Verificacion final"
sudo -u "$USUARIO_APP" ${PHP_BIN} artisan sigi:diagnostico || echo "REVISE los puntos marcados con X arriba."
curl -s -o /dev/null -w "Pagina de inicio: HTTP %{http_code}\n" -H "Host: ${DOMINIO:-localhost}" "http://127.0.0.1:${PUERTO:-80}/login" || true
systemctl is-active --quiet sigi-queue && echo "Cola: ACTIVA" || echo "Cola: REVISAR (journalctl -u sigi-queue)"
df -h "$RUTA" | tail -1

if [[ "${RESTAURADO:-0}" -eq 1 ]]; then
    SIGUIENTE="  Se restauraron los datos del colegio: entre con los mismos usuarios y contrasenas de siempre."
else
    SIGUIENTE="  Siguiente paso (una sola vez): crear el primer Administrador real
     cd ${RUTA} && sudo -u ${USUARIO_APP} ${PHP_BIN} artisan sigi:crear-administrador --todos-los-roles
  Para Google Drive: pegar las credenciales en ${RUTA}/.env y ejecutar
     sudo -u ${USUARIO_APP} ${PHP_BIN} artisan config:clear && sudo -u ${USUARIO_APP} ${PHP_BIN} artisan optimize"
fi

cat <<EOF

=====================================================================
  SIGI instalado en: ${URL_SIGI}
  Base de datos: ${DB_NOMBRE} / usuario ${DB_USUARIO}
  (La clave quedo guardada SOLO en ${RUTA}/.env)

${SIGUIENTE}

$( [[ -n "$PUERTO" ]] && printf '  SIGI usa su propio puerto (%s) para convivir con los otros sistemas.\n  Si el servidor tiene firewall, abra ese puerto (ej.: sudo ufw allow %s/tcp).\n\n' "$PUERTO" "$PUERTO" )
  IMPORTANTE: SIGI no hace respaldos. Si falla el disco, se pierden los datos.
=====================================================================
EOF

#!/usr/bin/env bash
# =============================================================================
#  SIGI - Actualizar un servidor ya instalado a una version nueva (sin perder datos)
#
#  En el servidor (cambie 1.4 por la version publicada en GitHub > Releases):
#        cd /tmp
#        wget -O sigi-nuevo.tar.gz https://github.com/sigipolitecnico-sketch/sigi/archive/refs/tags/v1.4.tar.gz
#        tar -xzf sigi-nuevo.tar.gz && cd sigi-1.4
#        sudo bash scripts/actualizar-servidor.sh /var/www/sigi
#
#  Que hace:
#   - Pone SIGI en mantenimiento unos minutos.
#   - Guarda UNA copia de la base de datos tal como estaba antes de actualizar en
#     /var/backups/sigi/antes-de-actualizar.dump (se reemplaza en cada actualizacion;
#     no es un sistema de respaldos, es la red de seguridad de la actualizacion).
#   - Reemplaza el codigo de /var/www/sigi por el nuevo, CONSERVANDO .env (claves y
#     Google Drive) y storage/ (archivos y logs).
#   - Instala dependencias, compila la interfaz, aplica migraciones nuevas
#     (las migraciones nunca borran datos) y reinicia la cola.
#  Si algo falla, el codigo anterior queda en /var/www/sigi-anterior para volver atras.
#
#  Volver atras (solo si la version nueva salio mal):
#     sudo rm -rf /var/www/sigi && sudo mv /var/www/sigi-anterior /var/www/sigi
#     sudo -u postgres pg_restore -p PUERTO --clean --if-exists --no-owner --role=sigi_prod \
#          -d sigi_produccion /var/backups/sigi/antes-de-actualizar.dump
#     sudo systemctl restart php8.4-fpm sigi-queue
#  OJO: al restaurar la copia se pierde lo que se registro DESPUES de actualizar.
# =============================================================================
set -euo pipefail
NUEVO="$(cd "$(dirname "$0")/.." && pwd)"
DESTINO="${1:-/var/www/sigi}"
PHP_BIN="/usr/bin/php8.4"

falla() { echo "ERROR: $*" >&2; exit 1; }
paso() { echo; echo "==> $*"; }

[[ $EUID -eq 0 ]] || falla "Ejecute con sudo."
[[ -f "$DESTINO/.env" ]] || falla "No hay un SIGI instalado en $DESTINO (falta .env)."
[[ "$NUEVO" != "$DESTINO" ]] || falla "Ejecute el script desde la carpeta de la version NUEVA, no desde $DESTINO."
USUARIO_APP="$(stat -c %U "$DESTINO/.env")"

valor_env() { grep -E "^$1=" "$DESTINO/.env" | tail -1 | cut -d= -f2- | tr -d '"'; }
DB_PUERTO="$(valor_env DB_PORT)"; DB_PUERTO="${DB_PUERTO:-5432}"
DB_NOMBRE="$(valor_env DB_DATABASE)"
[[ -n "$DB_NOMBRE" ]] || falla "No se encontro DB_DATABASE en $DESTINO/.env"

paso "1/6 Modo mantenimiento"
sudo -u "$USUARIO_APP" $PHP_BIN "$DESTINO/artisan" down --retry=60 || true

paso "2/6 Copia de la base de datos antes de actualizar"
COPIA=/var/backups/sigi/antes-de-actualizar.dump
mkdir -p /var/backups/sigi && chmod 700 /var/backups/sigi
if ! sudo -u postgres pg_dump -p "$DB_PUERTO" -Fc "$DB_NOMBRE" > "${COPIA}.tmp"; then
    rm -f "${COPIA}.tmp"
    sudo -u "$USUARIO_APP" $PHP_BIN "$DESTINO/artisan" up || true
    falla "No se pudo copiar la base de datos: NO se actualizo nada."
fi
mv -f "${COPIA}.tmp" "$COPIA"; chmod 600 "$COPIA"
echo "Copia guardada en $COPIA ($(du -h "$COPIA" | cut -f1))"

paso "3/6 Copiando el codigo nuevo (se conservan .env y storage/)"
rm -rf "${DESTINO}-anterior"
cp -a "$DESTINO" "${DESTINO}-anterior"
find "$DESTINO" -mindepth 1 -maxdepth 1 ! -name .env ! -name storage -exec rm -rf {} +
( cd "$NUEVO" && tar -c --exclude=./.env --exclude=./storage --exclude=./datos --exclude=./.git --exclude=./node_modules . ) | tar -x -C "$DESTINO"
chown -R "${USUARIO_APP}:www-data" "$DESTINO"

paso "4/6 Dependencias e interfaz"
cd "$DESTINO"
# www-data no tiene carpeta personal con permiso de escritura: composer y npm usan una temporal
CASA_TMP="$(mktemp -d /tmp/sigi-compilar.XXXX)"; chown "$USUARIO_APP" "$CASA_TMP"
como_app() { sudo -u "$USUARIO_APP" env HOME="$CASA_TMP" COMPOSER_HOME="$CASA_TMP/composer" "$@"; }
if [[ ! -f vendor/autoload.php ]]; then
    [[ -f composer.phar ]] || como_app bash -c "curl -fsSL https://getcomposer.org/installer | ${PHP_BIN}"
    como_app $PHP_BIN composer.phar install --no-dev --optimize-autoloader --no-interaction
fi
if [[ ! -f public/build/manifest.json ]]; then
    # La version descargada de GitHub trae el codigo sin compilar: hace falta Node.js 22
    if ! command -v node >/dev/null 2>&1 || [[ "$(node -v | sed 's/v//' | cut -d. -f1)" -lt 22 ]]; then
        curl -fsSL https://deb.nodesource.com/setup_22.x | bash -
        apt-get install -y nodejs
    fi
    como_app npm ci --no-audit --no-fund
    como_app npm run build
    rm -rf node_modules
fi
rm -rf "$CASA_TMP"

paso "5/6 Migraciones y cache"
sudo -u "$USUARIO_APP" $PHP_BIN artisan migrate --force
sudo -u "$USUARIO_APP" $PHP_BIN artisan optimize:clear
sudo -u "$USUARIO_APP" $PHP_BIN artisan optimize
chmod -R 775 storage bootstrap/cache

paso "6/6 Reiniciando servicios"
systemctl restart php8.4-fpm sigi-queue
sudo -u "$USUARIO_APP" $PHP_BIN artisan up
sudo -u "$USUARIO_APP" $PHP_BIN artisan sigi:diagnostico || true

echo
echo "Actualizacion terminada. La version anterior quedo en ${DESTINO}-anterior"
echo "y la copia de la base de antes de actualizar en $COPIA"
echo "(borrela cuando confirme que todo funciona: sudo rm -rf ${DESTINO}-anterior)"

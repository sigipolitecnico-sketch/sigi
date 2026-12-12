#!/usr/bin/env bash
# =============================================================================
#  SIGI - Actualizar un servidor ya instalado a una version nueva (sin perder datos)
#
#  1. Descargue la version nueva desde GitHub (boton "Code > Download ZIP" o una
#     "Release") y descomprimala en el servidor, por ejemplo en /tmp/sigi-nuevo
#  2. Ejecute DESDE ESA CARPETA NUEVA:
#        sudo bash scripts/actualizar-servidor.sh /var/www/sigi
#
#  Que hace:
#   - Pone SIGI en mantenimiento unos minutos.
#   - Reemplaza el codigo de /var/www/sigi por el nuevo, CONSERVANDO .env (claves y
#     Google Drive) y storage/ (archivos y logs).
#   - Instala dependencias, compila la interfaz, aplica migraciones nuevas
#     (las migraciones nunca borran datos) y reinicia la cola.
#  Si algo falla, el codigo anterior queda en /var/www/sigi-anterior para volver atras.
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

paso "1/5 Modo mantenimiento"
sudo -u "$USUARIO_APP" $PHP_BIN "$DESTINO/artisan" down --retry=60 || true

paso "2/5 Copiando el codigo nuevo (se conservan .env y storage/)"
rm -rf "${DESTINO}-anterior"
cp -a "$DESTINO" "${DESTINO}-anterior"
find "$DESTINO" -mindepth 1 -maxdepth 1 ! -name .env ! -name storage -exec rm -rf {} +
( cd "$NUEVO" && tar -c --exclude=./.env --exclude=./storage --exclude=./datos --exclude=./.git --exclude=./node_modules . ) | tar -x -C "$DESTINO"
chown -R "${USUARIO_APP}:www-data" "$DESTINO"

paso "3/5 Dependencias e interfaz"
cd "$DESTINO"
if [[ ! -f vendor/autoload.php ]]; then
    [[ -f composer.phar ]] || sudo -u "$USUARIO_APP" bash -c "curl -fsSL https://getcomposer.org/installer | ${PHP_BIN}"
    sudo -u "$USUARIO_APP" $PHP_BIN composer.phar install --no-dev --optimize-autoloader --no-interaction
fi
if [[ ! -f public/build/manifest.json ]]; then
    sudo -u "$USUARIO_APP" npm ci --no-audit --no-fund
    sudo -u "$USUARIO_APP" npm run build
    rm -rf node_modules
fi

paso "4/5 Migraciones y cache"
sudo -u "$USUARIO_APP" $PHP_BIN artisan migrate --force
sudo -u "$USUARIO_APP" $PHP_BIN artisan optimize:clear
sudo -u "$USUARIO_APP" $PHP_BIN artisan optimize
chmod -R 775 storage bootstrap/cache

paso "5/5 Reiniciando servicios"
systemctl restart php8.4-fpm sigi-queue
sudo -u "$USUARIO_APP" $PHP_BIN artisan up
sudo -u "$USUARIO_APP" $PHP_BIN artisan sigi:diagnostico || true

echo
echo "Actualizacion terminada. La version anterior quedo en ${DESTINO}-anterior"
echo "(borrela cuando confirme que todo funciona: sudo rm -rf ${DESTINO}-anterior)"

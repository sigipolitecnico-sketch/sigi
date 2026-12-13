#!/usr/bin/env bash
# =============================================================================
#  SIGI - Exportar los datos de un servidor para MUDAR SIGI a otro servidor
#
#  Uso (en el servidor ACTUAL, donde SIGI funciona):
#     sudo bash /var/www/sigi/scripts/exportar-datos-servidor.sh
#
#  Crea /root/sigi-datos-AAAAMMDD-HHMM.tar.gz con la carpeta datos/:
#     sigi.dump      copia completa de la base (alumnos, pagos, usuarios...)
#     secretos.env   APP_KEY y credenciales de Google Drive
#     archivos/      archivos guardados en el servidor (constancias, vouchers pendientes)
#
#  En el servidor NUEVO (ver docs/INSTALACION.md, "Mudar SIGI a otro servidor"):
#     1. Poner el codigo en /var/www/sigi (Release de GitHub descomprimido).
#     2. tar -xzf sigi-datos-....tar.gz -C /var/www/sigi        (crea /var/www/sigi/datos)
#     3. cd /var/www/sigi && sudo bash scripts/instalar-produccion.sh
#
#  CONFIDENCIAL: el archivo tiene datos personales y claves. No se envia por correo
#  ni se sube a internet. Se borra de ambos servidores despues de la mudanza.
# =============================================================================
set -euo pipefail
RUTA="${1:-/var/www/sigi}"
falla() { echo "ERROR: $*" >&2; exit 1; }

[[ $EUID -eq 0 ]] || falla "Ejecute con sudo."
[[ -f "$RUTA/.env" ]] || falla "No hay un SIGI instalado en $RUTA (falta .env)."
valor_env() { grep -E "^$1=" "$RUTA/.env" | tail -1 | cut -d= -f2- | tr -d '"'; }

DB_PUERTO="$(valor_env DB_PORT)"; DB_PUERTO="${DB_PUERTO:-5432}"
DB_NOMBRE="$(valor_env DB_DATABASE)"
[[ -n "$DB_NOMBRE" ]] || falla "No se encontro DB_DATABASE en $RUTA/.env"

TMP="$(mktemp -d /tmp/sigi-exportar.XXXX)"; chmod 700 "$TMP"
trap 'rm -rf "$TMP"' EXIT
mkdir -p "$TMP/datos/archivos"

echo "==> Copiando la base de datos ${DB_NOMBRE} (puerto ${DB_PUERTO})"
sudo -u postgres pg_dump -p "$DB_PUERTO" -Fc --no-owner --no-privileges "$DB_NOMBRE" > "$TMP/datos/sigi.dump"

echo "==> Copiando claves de la aplicacion y de Google Drive"
for k in APP_KEY GOOGLE_DRIVE_CLIENT_ID GOOGLE_DRIVE_CLIENT_SECRET GOOGLE_DRIVE_REFRESH_TOKEN \
         GOOGLE_DRIVE_ROOT_FOLDER_ID GOOGLE_DRIVE_ROOT_FOLDER_NAME; do
    v="$(valor_env "$k" || true)"
    [[ -n "$v" ]] && echo "${k}=${v}"
done > "$TMP/datos/secretos.env"

echo "==> Copiando archivos guardados en el servidor"
if [[ -d "$RUTA/storage/app/private" ]]; then cp -a "$RUTA/storage/app/private/." "$TMP/datos/archivos/"; fi

SALIDA="/root/sigi-datos-$(date +%Y%m%d-%H%M).tar.gz"
tar -czf "$SALIDA" -C "$TMP" datos
chmod 600 "$SALIDA"
echo
echo "Listo: $SALIDA ($(du -h "$SALIDA" | cut -f1))"
echo "CONFIDENCIAL: contiene datos personales y claves. Copielo al servidor nuevo y borrelo despues."

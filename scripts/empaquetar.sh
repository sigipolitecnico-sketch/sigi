#!/usr/bin/env bash
# =============================================================================
#  Arma los paquetes de ENTREGA de SIGI (con los datos del colegio) a partir del
#  último commit:
#    SIGI-Servidor.tar.gz   para un servidor Ubuntu 22.04/24.04 (instalador en 1 comando)
#    SIGI-Windows.zip       para una PC con Windows (sin internet, plan B)
#
#  Ambos llevan la carpeta datos/ con:
#    sigi.dump      copia completa de la base (alumnos, pagos, usuarios...)
#    secretos.env   APP_KEY y credenciales de Google Drive
#    archivos/      archivos guardados en el servidor (constancias, vouchers pendientes)
#
#  ¡NUNCA subir estos paquetes a GitHub! Tienen datos personales y contraseñas.
#
#  Uso (en Git Bash, desde la carpeta del proyecto, con la base local encendida):
#     bash scripts/empaquetar.sh [CARPETA_SALIDA]
#  Requiere ../sigi-runtime (PHP y PostgreSQL portables).
# =============================================================================
set -euo pipefail
PROY="$(cd "$(dirname "$0")/.." && pwd -W)"   # ruta estilo C:/... para git y php nativos
RT="${SIGI_RUNTIME:-$PROY/../sigi-runtime}"
SALIDA="${1:-$PROY/../SIGI-entrega}"
PHP="$RT/php/php.exe"
COMPOSER="$RT/composer.phar"
PGBIN="$RT/pgsql/bin"

[[ -z "$(git -C "$PROY" status --porcelain)" ]] || { echo "Hay cambios sin commit; haga commit antes de empaquetar."; exit 1; }

leer_env() { grep -E "^$1=" "$PROY/.env" | tail -1 | cut -d= -f2- | sed -e 's/^"//' -e 's/"$//'; }

rm -rf "$SALIDA" && mkdir -p "$SALIDA"
SALIDA="$(cd "$SALIDA" && pwd -W)"
TMPD="$SALIDA/_tmp" && mkdir -p "$TMPD"

# ---------------------------------------------------------------- Datos
echo "==> Copiando la base de datos (pg_dump)"
D="$TMPD/datos"
mkdir -p "$D/archivos"
PGPASSWORD="$(leer_env DB_PASSWORD)" "$PGBIN/pg_dump.exe" -h "$(leer_env DB_HOST)" -p "$(leer_env DB_PORT)" \
    -U "$(leer_env DB_USERNAME)" -Fc --no-owner --no-privileges -f "$D/sigi.dump" "$(leer_env DB_DATABASE)"
{
    for k in APP_KEY GOOGLE_DRIVE_CLIENT_ID GOOGLE_DRIVE_CLIENT_SECRET GOOGLE_DRIVE_REFRESH_TOKEN GOOGLE_DRIVE_ROOT_FOLDER_ID GOOGLE_DRIVE_ROOT_FOLDER_NAME; do
        v="$(leer_env "$k" || true)"
        if [[ -n "$v" ]]; then echo "${k}=${v}"; fi
    done
} > "$D/secretos.env"
if [[ -d "$PROY/storage/app/private" ]]; then cp -r "$PROY/storage/app/private/." "$D/archivos/"; fi

echo "==> Compilando la interfaz"
(cd "$PROY" && npx vite build >/dev/null)

# Código limpio del último commit + dependencias PHP de producción + interfaz compilada
preparar_app() {
    local destino="$1"
    mkdir -p "$destino"
    git -C "$PROY" archive HEAD | tar -x -C "$destino"
    cp -r "$PROY/public/build" "$destino/public/build"
    (cd "$destino" && "$PHP" "$COMPOSER" install --no-dev --optimize-autoloader --no-interaction --no-progress -q)
    rm -rf "$destino/tests" "$destino/.github" "$destino/instalador"
}

# ---------------------------------------------------------------- Servidor
echo "==> Paquete para servidor"
S="$TMPD/SIGI-Servidor"
preparar_app "$S"
rm -rf "$S/scripts/windows"
cp -r "$D" "$S/datos"
find "$S/scripts" -name '*.sh' -exec sed -i 's/\r$//' {} +
cat > "$S/LEEME-INSTALAR.txt" <<'EOF'
SIGI - Instalacion en un servidor nuevo (Ubuntu 22.04 o 24.04, con internet)
============================================================================
1. Copie SIGI-Servidor.tar.gz al servidor (desde PowerShell: scp SIGI-Servidor.tar.gz usuario@IP:).
2. En el servidor ejecute:
      sudo mkdir -p /var/www && sudo tar -xzf SIGI-Servidor.tar.gz -C /var/www
      sudo mv /var/www/SIGI-Servidor /var/www/sigi
      cd /var/www/sigi
      sudo bash scripts/instalar-produccion.sh
   (Si el colegio tiene un dominio que ya apunta al servidor, agregue:
      --dominio sigi.colegio.edu.pe     y se activa https automaticamente.)
3. Al terminar, abra en el navegador la direccion que muestra el instalador y entre
   con los mismos usuarios y contrasenas de siempre.
4. El instalador termina con un "Diagnostico": todo debe salir con check verde,
   en especial "Google Drive conectado".

La carpeta datos/ tiene datos personales y contrasenas: borre el .tar.gz del
servidor despues de instalar y NO lo suba a GitHub ni lo comparta.
Mas detalle: docs/INSTALACION.md
EOF
sed -i 's/$/\r/' "$S/LEEME-INSTALAR.txt"

# ---------------------------------------------------------------- Windows
echo "==> Paquete para Windows"
W="$TMPD/SIGI"
mkdir -p "$W/runtime"
preparar_app "$W/app"
git -C "$PROY" archive HEAD instalador/windows | tar -x -C "$TMPD"
cp -r "$TMPD/instalador/windows/." "$W/" && rm -rf "$TMPD/instalador"
cp -r "$D" "$W/datos"
# Windows necesita fin de línea CRLF en .bat/.ps1/.txt (cmd.exe falla con etiquetas y bloques en LF)
find "$W" -maxdepth 2 \( -name '*.bat' -o -name '*.ps1' -o -name '*.txt' \) -not -path '*/runtime/*' -exec sed -i 's/\r*$/\r/' {} +
find "$W/app/scripts/windows" -type f -exec sed -i 's/\r*$/\r/' {} +

echo "==> Copiando PHP y PostgreSQL portables (sin pgAdmin ni documentación)"
mkdir -p "$W/runtime/php" "$W/runtime/pgsql"
(cd "$RT/php" && tar -c --exclude=dev --exclude=extras --exclude='php8embed.lib' --exclude='phpdbg.exe' --exclude='php8phpdbg.dll' --exclude='php.ini' --exclude='php.ini-*' .) | tar -x -C "$W/runtime/php"
# cacert.pem: certificados para que PHP pueda conectarse a Google Drive (subida de vouchers)
sed -E -e "s#^extension_dir *=.*#extension_dir = \"__PHP_DIR__/ext\"#" \
       -e "s#^;?curl.cainfo *=.*#curl.cainfo = \"__PHP_DIR__/cacert.pem\"#" \
       -e "s#^;?openssl.cafile *=.*#openssl.cafile = \"__PHP_DIR__/cacert.pem\"#" \
       "$RT/php/php.ini" > "$W/runtime/php/php.ini.plantilla"
test -f "$W/runtime/php/cacert.pem" || { echo "Falta runtime/php/cacert.pem (certificados para Google Drive)"; exit 1; }
cp -r "$RT/pgsql/bin" "$RT/pgsql/lib" "$RT/pgsql/share" "$W/runtime/pgsql/"
# Runtime de Visual C++ junto a los programas, para PCs que no lo tengan instalado
for dll in vcruntime140.dll vcruntime140_1.dll msvcp140.dll; do
    cp "/c/Windows/System32/$dll" "$W/runtime/php/" && cp "/c/Windows/System32/$dll" "$W/runtime/pgsql/bin/"
done

echo "==> Comprimiendo"
python - "$TMPD" "$SALIDA" <<'PY'
import os, sys, tarfile, zipfile
tmp, salida = sys.argv[1], sys.argv[2]
with tarfile.open(os.path.join(salida, "SIGI-Servidor.tar.gz"), "w:gz") as t:
    t.add(os.path.join(tmp, "SIGI-Servidor"), arcname="SIGI-Servidor")
with zipfile.ZipFile(os.path.join(salida, "SIGI-Windows.zip"), "w", zipfile.ZIP_DEFLATED, compresslevel=6) as z:
    raiz = os.path.join(tmp, "SIGI")
    for d, _, archivos in os.walk(raiz):
        for a in archivos:
            ruta = os.path.join(d, a)
            z.write(ruta, os.path.relpath(ruta, tmp))
for n in ("SIGI-Servidor.tar.gz", "SIGI-Windows.zip"):
    print(f"{n}: {os.path.getsize(os.path.join(salida, n)) / 1e6:.0f} MB")
PY
rm -rf "$TMPD"
echo "Listo: $SALIDA"

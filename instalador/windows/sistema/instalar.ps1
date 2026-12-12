# =============================================================================
#  SIGI - Instalador para Windows (no necesita internet ni permisos de administrador)
#  Lo ejecuta "INSTALAR SIGI.bat". Deja todo dentro de esta misma carpeta:
#    runtime\php      PHP portable          runtime\pgsql   PostgreSQL 16 portable
#    runtime\pgdata   datos de SIGI          app             el sistema
# =============================================================================
$ErrorActionPreference = 'Stop'
$raiz   = Split-Path -Parent $PSScriptRoot
$app    = Join-Path $raiz 'app'
$rt     = Join-Path $raiz 'runtime'
$php    = Join-Path $rt 'php\php.exe'
$pgbin  = Join-Path $rt 'pgsql\bin'
$pgdata = Join-Path $rt 'pgdata'
$config = Join-Path $PSScriptRoot 'config.cmd'
$datos  = Join-Path $raiz 'datos\carga-inicial\2026'
$dump   = Join-Path $raiz 'datos\sigi.dump'          # paquete de entrega con los datos del colegio
$restaurar = Test-Path $dump

function Paso($texto) { Write-Host ""; Write-Host "==> $texto" -ForegroundColor Cyan }
function Ok($texto)   { Write-Host "    $texto" -ForegroundColor Green }
function Falla($texto) {
    Write-Host ""; Write-Host "[X] $texto" -ForegroundColor Red
    if (-not $desatendida) { Read-Host "Presione Enter para cerrar" }; exit 1
}
function PuertoLibre([int]$desde) {
    for ($p = $desde; $p -lt $desde + 100; $p++) {
        try { $l = [System.Net.Sockets.TcpListener]::new([System.Net.IPAddress]::Loopback, $p); $l.Start(); $l.Stop(); return $p } catch { }
    }
    Falla "No hay puertos libres desde el $desde."
}
function Artisan { & $php artisan @args; if ($LASTEXITCODE -ne 0) { Falla "Fallo: php artisan $($args -join ' ')" } }
# pg_ctl deja a PostgreSQL heredando la salida de la consola: si se usa "| Out-Null" PowerShell
# se queda esperando para siempre. Se lanza aparte (sin heredar nada) y solo se espera a pg_ctl.
function IniciarPostgres([int]$puerto) {
    $psi = New-Object System.Diagnostics.ProcessStartInfo
    $psi.FileName = Join-Path $pgbin 'pg_ctl.exe'
    $psi.Arguments = "-D `"$pgdata`" -l `"$(Join-Path $rt 'pg.log')`" -o `"-p $puerto`" -w -t 60 start"
    $psi.UseShellExecute = $true
    $psi.WindowStyle = 'Hidden'
    $proc = [System.Diagnostics.Process]::Start($psi)
    $proc.WaitForExit()
    return $proc.ExitCode
}
# Instalacion desatendida (pruebas): SIGI_DESATENDIDA=1 o SIGI_ADMIN_PASSWORD definido
$desatendida = [bool]$env:SIGI_ADMIN_PASSWORD -or [bool]$env:SIGI_DESATENDIDA
function ClaveAleatoria { -join ((48..57) + (65..90) + (97..122) | Get-Random -Count 24 | ForEach-Object { [char]$_ }) }

Clear-Host
Write-Host "=============================================================" -ForegroundColor Yellow
Write-Host "  SIGI - I.E. Politecnico Rafael Santiago Loayza Guevara"     -ForegroundColor Yellow
Write-Host "  Instalacion en esta computadora"                            -ForegroundColor Yellow
Write-Host "=============================================================" -ForegroundColor Yellow

if ($raiz -match '[^\x20-\x7E]') {
    Write-Host ""
    Write-Host "[!] La carpeta tiene tildes o letras especiales: $raiz" -ForegroundColor Yellow
    Write-Host "    PostgreSQL puede fallar. Se recomienda mover la carpeta SIGI a C:\SIGI y volver a ejecutar." -ForegroundColor Yellow
    if (-not $desatendida -and (Read-Host "    Continuar de todos modos? (S/N)") -notmatch '^[sS]') { exit 1 }
}

if ((Test-Path (Join-Path $app '.env')) -and (Test-Path $pgdata)) {
    Write-Host ""
    Write-Host "SIGI ya esta instalado en esta carpeta. Use 'INICIAR SIGI' para abrirlo." -ForegroundColor Green
    Read-Host "Presione Enter para cerrar"; exit 0
}

# --- 1. Componentes ----------------------------------------------------------
Paso "1/7 Revisando componentes"
& (Join-Path $PSScriptRoot 'ajustar-php.ps1')
& $php -r "exit(extension_loaded('pdo_pgsql') && extension_loaded('intl') && extension_loaded('zip') ? 0 : 1);"
if ($LASTEXITCODE -ne 0) { Falla "PHP no inicia correctamente. Instale 'Microsoft Visual C++ Redistributable 2015-2022 (x64)' y vuelva a intentar." }
Ok "PHP $(& $php -r 'echo PHP_VERSION;') listo"

$puertoBd  = PuertoLibre 5433
$puertoWeb = PuertoLibre 8000
Ok "Puertos: base de datos $puertoBd, web $puertoWeb"

# --- 2. Base de datos --------------------------------------------------------
Paso "2/7 Creando la base de datos (PostgreSQL 16)"
$claveBd = ClaveAleatoria
$archivoClave = Join-Path $env:TEMP "sigi-pw-$([guid]::NewGuid()).txt"
[IO.File]::WriteAllText($archivoClave, $claveBd)
if (Test-Path $pgdata) { Remove-Item -Recurse -Force $pgdata }
& (Join-Path $pgbin 'initdb.exe') -D $pgdata -U sigi -E UTF8 --locale=C -A scram-sha-256 --pwfile=$archivoClave | Out-Null
$codigo = $LASTEXITCODE
Remove-Item $archivoClave -Force
if ($codigo -ne 0) { Falla "No se pudo crear la base de datos (initdb)." }

if ((IniciarPostgres $puertoBd) -ne 0) { Falla "PostgreSQL no inicio. Revise runtime\pg.log" }
$env:PGPASSWORD = $claveBd
& (Join-Path $pgbin 'createdb.exe') -h 127.0.0.1 -p $puertoBd -U sigi sigi
if ($LASTEXITCODE -ne 0) { Falla "No se pudo crear la base 'sigi'." }
Ok "Base de datos creada"

# --- 3. Configuracion --------------------------------------------------------
Paso "3/7 Configurando SIGI"
$env_ = Get-Content (Join-Path $app '.env.example') -Raw
$valores = @{
    'APP_ENV' = 'production'; 'APP_DEBUG' = 'false'; 'APP_URL' = "http://127.0.0.1:$puertoWeb"; 'LOG_LEVEL' = 'warning'
    'DB_HOST' = '127.0.0.1'; 'DB_PORT' = "$puertoBd"; 'DB_DATABASE' = 'sigi'; 'DB_USERNAME' = 'sigi'; 'DB_PASSWORD' = $claveBd
}
foreach ($k in $valores.Keys) { $env_ = [regex]::Replace($env_, "(?m)^$k=.*$", "$k=$($valores[$k])") }
[IO.File]::WriteAllText((Join-Path $app '.env'), $env_)
"@echo off`r`nset `"PG_PORT=$puertoBd`"`r`nset `"WEB_PORT=$puertoWeb`"`r`n" | Set-Content -Encoding ASCII $config

Push-Location $app
Artisan key:generate --force --no-interaction
# Datos del colegio: APP_KEY original y credenciales de Google Drive
$secretos = Join-Path $raiz 'datos\secretos.env'
if ($restaurar -and (Test-Path $secretos)) {
    $env_ = [IO.File]::ReadAllText((Join-Path $app '.env'))
    foreach ($linea in Get-Content $secretos) {
        if ($linea -match '^([A-Z_]+)=(.*)$') {
            $k = $Matches[1]; $v = $Matches[2]
            if ($env_ -match "(?m)^$k=") { $env_ = [regex]::Replace($env_, "(?m)^$k=.*$", { param($m) "$k=$v" }) } else { $env_ += "`n$k=$v" }
        }
    }
    [IO.File]::WriteAllText((Join-Path $app '.env'), $env_)
}
Ok "Configuracion lista"

# --- 4. Tablas ---------------------------------------------------------------
if ($restaurar) {
    Paso "4/7 Restaurando la base de datos del colegio"
    & (Join-Path $pgbin 'pg_restore.exe') -h 127.0.0.1 -p $puertoBd -U sigi --no-owner --no-privileges --no-comments --exit-on-error -d sigi $dump
    if ($LASTEXITCODE -ne 0) { Falla "No se pudo restaurar la base de datos (datos\sigi.dump)." }
    $archivos = Join-Path $raiz 'datos\archivos'
    if (Test-Path $archivos) {
        $destino = Join-Path $app 'storage\app\private'
        New-Item -ItemType Directory -Force -Path $destino | Out-Null
        Copy-Item -Recurse -Force (Join-Path $archivos '*') $destino
    }
    Artisan migrate --force --no-interaction
    Ok "Datos del colegio restaurados (mismos usuarios y contrasenas)"
} else {
Paso "4/7 Creando las tablas"
Artisan migrate --force --no-interaction
Artisan db:seed --force --no-interaction

# --- 5. Datos del colegio ----------------------------------------------------
Paso "5/7 Cargando ano escolar 2026, talleres, modulos y alumnos (SIAGIE)"
if (Test-Path $datos) { Artisan sigi:carga-inicial $datos --anio=2026 --no-interaction }
else { Write-Host "    No se encontro la carpeta de alumnos; se omite." -ForegroundColor Yellow }

# --- 6. Administrador --------------------------------------------------------
Paso "6/7 Cuenta del Administrador"
Write-Host "    Esta cuenta tiene acceso a todos los modulos. Guarde bien la contrasena."
# Instalacion desatendida (opcional): SIGI_ADMIN_USUARIO / SIGI_ADMIN_PASSWORD / SIGI_ADMIN_NOMBRE
$nombre = if ($desatendida) { $env:SIGI_ADMIN_NOMBRE } else { Read-Host "    Nombre del encargado de la cuenta" }
if (-not $nombre) { $nombre = 'Administrador SIGI' }
$usuario = if ($desatendida) { $env:SIGI_ADMIN_USUARIO } else { Read-Host "    Usuario para entrar (Enter = admin)" }
if (-not $usuario) { $usuario = 'admin' }
if ($desatendida) { $c1 = $env:SIGI_ADMIN_PASSWORD; if ($c1.Length -lt 8) { Falla "SIGI_ADMIN_PASSWORD debe tener al menos 8 caracteres." } }
while (-not $desatendida) {
    $c1 = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host "    Contrasena (minimo 8 caracteres)" -AsSecureString)))
    $c2 = [Runtime.InteropServices.Marshal]::PtrToStringAuto([Runtime.InteropServices.Marshal]::SecureStringToBSTR((Read-Host "    Repita la contrasena" -AsSecureString)))
    if ($c1.Length -lt 8) { Write-Host "    Debe tener al menos 8 caracteres." -ForegroundColor Yellow; continue }
    if ($c1 -ne $c2)      { Write-Host "    No coinciden, intente otra vez." -ForegroundColor Yellow; continue }
    break
}
Artisan sigi:crear-administrador "--nombre=$nombre" "--usuario=$usuario" "--password=$c1" --todos-los-roles --no-interaction
$c1 = $null; $c2 = $null
}

# --- 7. Acabado --------------------------------------------------------------
Paso "7/7 Optimizando y creando accesos directos"
Artisan route:cache --no-interaction
Artisan view:cache --no-interaction
& $php artisan sigi:diagnostico
Pop-Location
& (Join-Path $pgbin 'pg_ctl.exe') -D $pgdata stop -m fast | Out-Null

$escritorio = [Environment]::GetFolderPath('Desktop')
$shell = New-Object -ComObject WScript.Shell
foreach ($a in @(@('SIGI - Iniciar', 'INICIAR SIGI.bat'), @('SIGI - Detener', 'DETENER SIGI.bat'))) {
    $lnk = $shell.CreateShortcut((Join-Path $escritorio "$($a[0]).lnk"))
    $lnk.TargetPath = Join-Path $raiz $a[1]
    $lnk.WorkingDirectory = $raiz
    $lnk.IconLocation = (Join-Path $app 'public\favicon.ico')
    $lnk.Save()
}

Write-Host ""
Write-Host "=============================================================" -ForegroundColor Green
Write-Host "  SIGI quedo instalado." -ForegroundColor Green
Write-Host "  En el escritorio tiene 'SIGI - Iniciar' y 'SIGI - Detener'." -ForegroundColor Green
if ($restaurar) { Write-Host "  Direccion: http://127.0.0.1:$puertoWeb    (usuarios de siempre)" -ForegroundColor Green }
else { Write-Host "  Direccion: http://127.0.0.1:$puertoWeb    Usuario: $usuario" -ForegroundColor Green }
Write-Host "=============================================================" -ForegroundColor Green
if (-not $desatendida -and (Read-Host "Abrir SIGI ahora? (S/N)") -match '^[sS]') { Start-Process (Join-Path $raiz 'INICIAR SIGI.bat') -WorkingDirectory $raiz }

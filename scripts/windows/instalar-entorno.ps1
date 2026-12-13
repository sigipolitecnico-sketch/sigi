# ===========================================================================
#  SIGI - Instalacion del entorno local en Windows (sin permisos de administrador)
#
#  Descarga PHP 8.4 y PostgreSQL 16 portables en ..\sigi-runtime, crea la base de
#  datos, instala dependencias y deja el sistema listo con datos de demostracion.
#  Se puede ejecutar varias veces: lo que ya existe no se vuelve a descargar.
#
#  Uso (PowerShell, dentro de la carpeta del proyecto):
#     powershell -ExecutionPolicy Bypass -File scripts\windows\instalar-entorno.ps1
#  Requisito previo: Node.js 22 LTS o superior instalado (https://nodejs.org).
# ===========================================================================
$ErrorActionPreference = 'Stop'
$ProgressPreference = 'SilentlyContinue'

$Proyecto = (Resolve-Path (Join-Path $PSScriptRoot '..\..')).Path
$Runtime = if ($env:SIGI_RUNTIME) { $env:SIGI_RUNTIME } else { Join-Path (Split-Path $Proyecto -Parent) 'sigi-runtime' }
$PhpVersion = '8.4.28'
$PgFileId = '1260830'   # PostgreSQL 16.16 binarios Windows x64 (EnterpriseDB)
$PgPuerto = 5433

function Paso($t) { Write-Host "`n==> $t" -ForegroundColor Cyan }
function Ejecutar($exe, [string[]]$argumentos) {
    & $exe @argumentos
    if ($LASTEXITCODE -ne 0) { throw "Fallo: $exe $($argumentos -join ' ')" }
}

New-Item -ItemType Directory -Force -Path $Runtime | Out-Null
$Php = Join-Path $Runtime 'php\php.exe'
$PgBin = Join-Path $Runtime 'pgsql\bin'
$PgData = Join-Path $Runtime 'pgdata'
$Composer = Join-Path $Runtime 'composer.phar'

if (-not (Get-Command node -ErrorAction SilentlyContinue)) { throw 'Node.js no esta instalado. Instalelo desde https://nodejs.org y vuelva a ejecutar.' }

# --- PHP -------------------------------------------------------------------
if (-not (Test-Path $Php)) {
    Paso "Descargando PHP $PhpVersion"
    $zip = Join-Path $Runtime 'php.zip'
    Invoke-WebRequest "https://windows.php.net/downloads/releases/php-$PhpVersion-nts-Win32-vs17-x64.zip" -OutFile $zip
    Expand-Archive $zip -DestinationPath (Join-Path $Runtime 'php') -Force
    Remove-Item $zip
}
$ini = Join-Path $Runtime 'php\php.ini'
if (-not (Test-Path $ini)) {
    Paso 'Configurando php.ini'
    $ext = (Join-Path $Runtime 'php\ext') -replace '\\', '/'
    $c = Get-Content (Join-Path $Runtime 'php\php.ini-development') -Raw
    $c = $c -replace ';extension_dir = "ext"', "extension_dir = `"$ext`""
    foreach ($e in 'curl', 'fileinfo', 'gd', 'intl', 'mbstring', 'openssl', 'pdo_pgsql', 'pgsql', 'zip', 'sodium', 'pdo_sqlite', 'sqlite3', 'exif') {
        $c = $c -replace ";extension=$e(\r?\n)", "extension=$e`$1"
    }
    $c = $c -replace 'memory_limit = 128M', 'memory_limit = 1024M' -replace 'upload_max_filesize = 2M', 'upload_max_filesize = 30M' -replace 'post_max_size = 8M', 'post_max_size = 32M'
    $c += "`r`ndate.timezone=America/Lima`r`n"
    Set-Content $ini $c -Encoding ASCII
}
if (-not (Test-Path $Composer)) {
    Paso 'Descargando Composer'
    Invoke-WebRequest 'https://getcomposer.org/download/latest-stable/composer.phar' -OutFile $Composer
}

# --- PostgreSQL ------------------------------------------------------------
if (-not (Test-Path (Join-Path $PgBin 'pg_ctl.exe'))) {
    Paso 'Descargando PostgreSQL 16 (unos 380 MB, puede tardar)'
    $zip = Join-Path $Runtime 'pg.zip'
    Invoke-WebRequest "https://sbp.enterprisedb.com/getfile.jsp?fileid=$PgFileId" -OutFile $zip
    Expand-Archive $zip -DestinationPath $Runtime -Force
    Remove-Item $zip
}
$env:PATH = "$(Join-Path $Runtime 'php');$PgBin;$env:PATH"
if (-not (Test-Path $PgData)) {
    Paso 'Creando el cluster de PostgreSQL'
    Ejecutar (Join-Path $PgBin 'initdb.exe') @('-D', $PgData, '-U', 'postgres', '-A', 'trust', '-E', 'UTF8', '--locale=C')
}
& (Join-Path $PgBin 'pg_ctl.exe') -D $PgData status *> $null
if ($LASTEXITCODE -ne 0) {
    Paso "Iniciando PostgreSQL en el puerto $PgPuerto"
    Ejecutar (Join-Path $PgBin 'pg_ctl.exe') @('-D', $PgData, '-l', (Join-Path $Runtime 'pg.log'), '-o', "-p $PgPuerto", '-w', 'start')
}
$psql = Join-Path $PgBin 'psql.exe'
$existe = & $psql -p $PgPuerto -U postgres -At -c "select 1 from pg_roles where rolname='sigi'"
if ($existe -ne '1') { Ejecutar $psql @('-p', $PgPuerto, '-U', 'postgres', '-q', '-c', "create role sigi login superuser password 'sigi_local_dev'") }
foreach ($db in 'sigi', 'sigi_testing') {
    $hay = & $psql -p $PgPuerto -U postgres -At -c "select 1 from pg_database where datname='$db'"
    if ($hay -ne '1') { Ejecutar $psql @('-p', $PgPuerto, '-U', 'postgres', '-q', '-c', "create database $db owner sigi") }
}

# --- Proyecto --------------------------------------------------------------
Set-Location $Proyecto
foreach ($par in @(@('.env', 'sigi'), @('.env.testing', 'sigi_testing'))) {
    $archivo = $par[0]
    if (-not (Test-Path $archivo)) {
        Paso "Creando $archivo"
        $c = Get-Content '.env.example' -Raw
        $c = $c -replace '(?m)^DB_PORT=.*$', "DB_PORT=$PgPuerto" -replace '(?m)^DB_DATABASE=.*$', "DB_DATABASE=$($par[1])" `
                -replace '(?m)^DB_USERNAME=.*$', 'DB_USERNAME=sigi' -replace '(?m)^DB_PASSWORD=.*$', 'DB_PASSWORD=sigi_local_dev' `
                -replace '(?m)^APP_ENV=.*$', $(if ($archivo -eq '.env') { 'APP_ENV=local' } else { 'APP_ENV=testing' }) `
                -replace '(?m)^APP_DEBUG=.*$', 'APP_DEBUG=true' -replace '(?m)^APP_URL=.*$', 'APP_URL=http://127.0.0.1:8000'
        Set-Content $archivo $c -Encoding UTF8
    }
}

Paso 'Instalando dependencias PHP (composer install)'
Ejecutar $Php @($Composer, 'install', '--no-interaction')
Paso 'Instalando dependencias de la interfaz (npm ci)'
Ejecutar 'npm.cmd' @('ci', '--no-audit', '--no-fund')
Paso 'Compilando la interfaz (npm run build)'
Ejecutar 'npm.cmd' @('run', 'build')

if (-not (Select-String -Path '.env' -Pattern '^APP_KEY=base64:' -Quiet)) { Ejecutar $Php @('artisan', 'key:generate', '--force') }
if (-not (Select-String -Path '.env.testing' -Pattern '^APP_KEY=base64:' -Quiet)) { Ejecutar $Php @('artisan', 'key:generate', '--env=testing', '--force') }

Paso 'Creando tablas y datos de demostracion'
Ejecutar $Php @('artisan', 'migrate', '--seed', '--force')
Ejecutar $Php @('artisan', 'sigi:demo')
Ejecutar $Php @('artisan', 'sigi:diagnostico')

# Atajo para la terminal Git Bash (VS Code): "source ../sigi-runtime/env.sh" pone php, psql y composer a mano
$rtUnix = '/' + $Runtime.Substring(0,1).ToLower() + $Runtime.Substring(2).Replace('\', '/')
$envSh = "R=$rtUnix`nexport PATH=`"`$R/php:`$R/pgsql/bin:`$PATH`"`nalias composer=`"php $($Runtime.Replace('\','/'))/composer.phar`"`n"
[IO.File]::WriteAllText((Join-Path $Runtime 'env.sh'), $envSh)

Write-Host "`nListo. Inicie SIGI con scripts\windows\iniciar-sigi.bat (usuario admin / admin)." -ForegroundColor Green

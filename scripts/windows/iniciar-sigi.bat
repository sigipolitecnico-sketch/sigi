@echo off
setlocal
title SIGI - iniciando
rem ==========================================================================
rem  Inicia SIGI en esta PC: PostgreSQL portable, servidor web, cola y tareas.
rem  Uso: doble clic. Para detener: detener-sigi.bat
rem  Si PHP/PostgreSQL estan en otra carpeta, defina la variable SIGI_RUNTIME.
rem ==========================================================================
set "PROYECTO=%~dp0..\.."
for %%I in ("%PROYECTO%") do set "PROYECTO=%%~fI"
if not defined SIGI_RUNTIME set "SIGI_RUNTIME=%PROYECTO%\..\sigi-runtime"
for %%I in ("%SIGI_RUNTIME%") do set "SIGI_RUNTIME=%%~fI"
set "PHP=%SIGI_RUNTIME%\php\php.exe"
set "PGBIN=%SIGI_RUNTIME%\pgsql\bin"
set "PGDATA=%SIGI_RUNTIME%\pgdata"
set "PATH=%SIGI_RUNTIME%\php;%PGBIN%;%PATH%"

if not exist "%PHP%" (
    echo [X] No se encontro PHP en "%SIGI_RUNTIME%\php".
    echo     Ejecute primero scripts\windows\instalar-entorno.ps1
    pause & exit /b 1
)

echo [1/4] Base de datos PostgreSQL (puerto 5433)...
"%PGBIN%\pg_ctl.exe" -D "%PGDATA%" status >nul 2>&1
if errorlevel 1 (
    "%PGBIN%\pg_ctl.exe" -D "%PGDATA%" -l "%SIGI_RUNTIME%\pg.log" -o "-p 5433" -w start >nul
    if errorlevel 1 ( echo [X] PostgreSQL no inicio. Revise "%SIGI_RUNTIME%\pg.log" & pause & exit /b 1 )
)

cd /d "%PROYECTO%"
echo [2/4] Aplicando migraciones pendientes...
"%PHP%" artisan migrate --force --no-interaction
if errorlevel 1 ( echo [X] Fallo la migracion. & pause & exit /b 1 )

if not exist "public\build\manifest.json" (
    echo     Compilando la interfaz por primera vez...
    call npm run build
)

echo [3/4] Servidor, cola de trabajos y tareas programadas...
start "SIGI-servidor" /min "%PHP%" artisan serve --host=127.0.0.1 --port=8000
start "SIGI-cola" /min "%PHP%" artisan queue:work --tries=3 --timeout=180
start "SIGI-tareas" /min "%PHP%" artisan schedule:work

echo [4/4] Abriendo el navegador...
timeout /t 3 /nobreak >nul
start "" http://127.0.0.1:8000

echo.
echo  SIGI esta funcionando en http://127.0.0.1:8000
echo  Usuario de prueba: admin / admin
echo  Para detenerlo ejecute detener-sigi.bat
echo.
timeout /t 8 >nul

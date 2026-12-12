@echo off
setlocal
title SIGI - iniciando
set "RAIZ=%~dp0"
if not exist "%RAIZ%app\.env" (
    echo SIGI aun no esta instalado. Ejecute primero "INSTALAR SIGI.bat".
    pause & exit /b 1
)
call "%RAIZ%sistema\config.cmd"
set "PHPDIR=%RAIZ%runtime\php"
set "PGBIN=%RAIZ%runtime\pgsql\bin"
set "PGDATA=%RAIZ%runtime\pgdata"
set "PATH=%PHPDIR%;%PGBIN%;%PATH%"

powershell -NoProfile -ExecutionPolicy Bypass -File "%RAIZ%sistema\ajustar-php.ps1"

echo [1/3] Base de datos...
"%PGBIN%\pg_ctl.exe" -D "%PGDATA%" status >nul 2>&1
if errorlevel 1 (
    "%PGBIN%\pg_ctl.exe" -D "%PGDATA%" -l "%RAIZ%runtime\pg.log" -o "-p %PG_PORT%" -w start >nul
    if errorlevel 1 ( echo [X] La base de datos no inicio. Revise runtime\pg.log & pause & exit /b 1 )
)

cd /d "%RAIZ%app"
"%PHPDIR%\php.exe" artisan migrate --force --no-interaction >nul
if errorlevel 1 ( echo [X] Fallo la actualizacion de tablas. & pause & exit /b 1 )

echo [2/3] Servidor web, cola y tareas programadas...
start "SIGI-%WEB_PORT%-servidor" /min "%PHPDIR%\php.exe" artisan serve --host=127.0.0.1 --port=%WEB_PORT%
start "SIGI-%WEB_PORT%-cola" /min "%PHPDIR%\php.exe" artisan queue:work --tries=3 --backoff=30 --timeout=180
start "SIGI-%WEB_PORT%-tareas" /min "%PHPDIR%\php.exe" artisan schedule:work

echo [3/3] Abriendo el navegador...
timeout /t 3 /nobreak >nul
start "" http://127.0.0.1:%WEB_PORT%

echo.
echo  SIGI esta funcionando en http://127.0.0.1:%WEB_PORT%
echo  Para apagarlo use "DETENER SIGI".
timeout /t 6 >nul

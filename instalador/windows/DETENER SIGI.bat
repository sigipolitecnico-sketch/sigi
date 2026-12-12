@echo off
setlocal
set "RAIZ=%~dp0"
if exist "%RAIZ%sistema\config.cmd" call "%RAIZ%sistema\config.cmd"
rem Solo cierra las ventanas de ESTA instalacion (el puerto va en el titulo)
for %%V in (servidor cola tareas) do taskkill /FI "WINDOWTITLE eq SIGI-%WEB_PORT%-%%V*" /T /F >nul 2>&1
"%RAIZ%runtime\pgsql\bin\pg_ctl.exe" -D "%RAIZ%runtime\pgdata" stop -m fast >nul 2>&1
echo SIGI detenido.
timeout /t 3 >nul

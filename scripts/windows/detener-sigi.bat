@echo off
setlocal
rem Detiene los procesos de SIGI abiertos por iniciar-sigi.bat y apaga PostgreSQL portable.
set "PROYECTO=%~dp0..\.."
for %%I in ("%PROYECTO%") do set "PROYECTO=%%~fI"
if not defined SIGI_RUNTIME set "SIGI_RUNTIME=%PROYECTO%\..\sigi-runtime"

for %%V in (SIGI-servidor SIGI-cola SIGI-tareas) do taskkill /FI "WINDOWTITLE eq %%V*" /T /F >nul 2>&1
"%SIGI_RUNTIME%\pgsql\bin\pg_ctl.exe" -D "%SIGI_RUNTIME%\pgdata" stop -m fast >nul 2>&1
echo SIGI detenido.
timeout /t 3 >nul

# =============================================================================
#  SIGI - Actualizar una instalacion existente a esta version (sin perder datos)
#  Lo ejecuta "ACTUALIZAR SIGI.bat" DESDE LA CARPETA DE LA VERSION NUEVA.
#  Reemplaza solo el programa (carpeta app). Conserva la base de datos (runtime\pgdata),
#  la configuracion (.env) y los archivos (storage). Las migraciones se aplican al iniciar.
# =============================================================================
$ErrorActionPreference = 'Stop'
$nuevo = Split-Path -Parent $PSScriptRoot
function Falla($t) { Write-Host ""; Write-Host "[X] $t" -ForegroundColor Red; Read-Host "Presione Enter para cerrar"; exit 1 }

Write-Host "=============================================================" -ForegroundColor Yellow
Write-Host "  SIGI - Actualizar a una version nueva"         -ForegroundColor Yellow
Write-Host "=============================================================" -ForegroundColor Yellow
$instalado = Read-Host "Carpeta donde esta instalado (Enter = C:\SIGI)"
if (-not $instalado) { $instalado = "C:\SIGI" }
$instalado = $instalado.TrimEnd('\')
if (-not (Test-Path (Join-Path $instalado 'app\.env')) -or -not (Test-Path (Join-Path $instalado 'runtime\pgdata'))) {
    Falla "En $instalado no hay una instalacion (falta app\.env o runtime\pgdata)."
}
if ((Resolve-Path $instalado).Path -eq (Resolve-Path $nuevo).Path) {
    Falla "Esta es la misma carpeta instalada. Descomprima la version nueva en OTRA carpeta y ejecute ACTUALIZAR desde alli."
}

Write-Host "Deteniendo el sistema..."
& cmd /c "`"$(Join-Path $instalado 'DETENER SIGI.bat')`"" | Out-Null
# Copia de la base tal como estaba antes de actualizar (UNA sola; se reemplaza en cada actualizacion).
# Volver atras: detener el sistema, borrar runtime\pgdata y renombrar esta copia a "pgdata".
$pgdata = Join-Path $instalado 'runtime\pgdata'
$copia  = Join-Path $instalado 'runtime\pgdata-antes-de-actualizar'
Write-Host "Copiando la base de datos (antes de actualizar)..."
Start-Sleep -Seconds 2
robocopy $pgdata $copia /MIR /R:2 /W:2 /NFL /NDL /NJH /NJS /NP | Out-Null
if ($LASTEXITCODE -ge 8) { Falla "No se pudo copiar la base de datos (runtime\pgdata). NO se actualizo nada." }


$app = Join-Path $instalado 'app'
$anterior = Join-Path $instalado 'app-anterior'
if (Test-Path $anterior) { Remove-Item -Recurse -Force $anterior }
Rename-Item $app 'app-anterior'
Write-Host "Copiando la version nueva..."
Copy-Item -Recurse (Join-Path $nuevo 'app') $app
Copy-Item -Force (Join-Path $anterior '.env') (Join-Path $app '.env')
robocopy (Join-Path $anterior 'storage') (Join-Path $app 'storage') /E /NFL /NDL /NJH /NJS /NP | Out-Null
# Scripts de inicio/detencion de la version nueva (se conserva config.cmd con los puertos)
Get-ChildItem $nuevo -Filter *.bat | Where-Object { $_.Name -notlike 'INSTALAR*' } | Copy-Item -Destination $instalado -Force
Get-ChildItem (Join-Path $nuevo 'sistema') | Where-Object { $_.Name -ne 'config.cmd' } | Copy-Item -Destination (Join-Path $instalado 'sistema') -Force

Write-Host ""
Write-Host "Actualizado. Al iniciar se aplican los cambios de la base de datos (sin borrar datos)." -ForegroundColor Green
Write-Host "La version anterior quedo en $anterior (puede borrarla si todo funciona bien)." -ForegroundColor Green
Write-Host "La base de datos de antes de actualizar quedo copiada en $copia" -ForegroundColor Green
if ((Read-Host "Iniciar ahora? (S/N)") -match '^[sS]') { Start-Process (Join-Path $instalado 'INICIAR SIGI.bat') -WorkingDirectory $instalado }

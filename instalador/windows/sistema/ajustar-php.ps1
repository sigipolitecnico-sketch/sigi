# Deja php.ini apuntando a la carpeta actual de PHP (por si la carpeta SIGI se movio de lugar).
$phpDir = Join-Path (Split-Path -Parent $PSScriptRoot) 'runtime\php'
$plantilla = Join-Path $phpDir 'php.ini.plantilla'
$ini = (Get-Content $plantilla -Raw).Replace('__PHP_DIR__', $phpDir.Replace('\', '/'))
[IO.File]::WriteAllText((Join-Path $phpDir 'php.ini'), $ini)

$ErrorActionPreference = 'Stop'
$env:Path = [System.Environment]::GetEnvironmentVariable("Path", "Machine") + ";" + [System.Environment]::GetEnvironmentVariable("Path", "User")
$phpExe = (Get-Command php).Source
$extDir = Join-Path (Split-Path $phpExe) 'ext'
$root = $PSScriptRoot

Write-Host "Menjalankan PHP 8.5 + SQLite di http://localhost:8000 ..."
& $phpExe -d "extension_dir=$extDir" -d "extension=pdo_sqlite" -d "extension=sqlite3" -S localhost:8000 -t $root (Join-Path $root 'router.php')

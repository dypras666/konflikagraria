@echo off
setlocal
for /f "delims=" %%i in ('where php') do set "PHP_EXE=%%i" & goto :found
echo PHP tidak ditemukan di PATH.
exit /b 1
:found
for %%i in ("%PHP_EXE%") do set "PHP_DIR=%%~dpi"
set "EXT_DIR=%PHP_DIR%ext"
echo Menjalankan PHP 8.5 + SQLite di http://localhost:8000 ...
"%PHP_EXE%" -d "extension_dir=%EXT_DIR%" -d "extension=pdo_sqlite" -d "extension=sqlite3" -S localhost:8000 -t "%~dp0." "%~dp0router.php"

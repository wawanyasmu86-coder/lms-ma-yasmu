@echo off
setlocal
cd /d "%~dp0"
set "SEKOLAH_HTTP_PORT=%~1"
if not defined SEKOLAH_HTTP_PORT set "SEKOLAH_HTTP_PORT=8001"
php artisan migrate:status >nul 2>&1
if errorlevel 1 (
    echo Mulai MySQL di Laragon dan selesaikan instalasi terlebih dahulu.
    exit /b 1
)
start "Akidah - Penemuan Wi-Fi" cmd /k php artisan sekolah:discovery --port=%SEKOLAH_HTTP_PORT%
echo Web guru: http://127.0.0.1:%SEKOLAH_HTTP_PORT%
php artisan serve --host=0.0.0.0 --port=%SEKOLAH_HTTP_PORT% --tries=1

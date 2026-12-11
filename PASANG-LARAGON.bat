@echo off
setlocal
cd /d "%~dp0"
where php >nul 2>&1
if errorlevel 1 (
    echo Buka Terminal dari aplikasi Laragon.
    exit /b 1
)
if not exist ".env" (
    copy ".env.example" ".env" >nul
    if errorlevel 1 exit /b 1
)
if not exist "vendor\autoload.php" (
    where composer >nul 2>&1
    if errorlevel 1 (
        echo Composer belum tersedia pada Terminal Laragon.
        exit /b 1
    )
    set "COMPOSER_MAX_PARALLEL_HTTP=1"
    call composer install --no-dev --prefer-dist --no-interaction
    if errorlevel 1 exit /b 1
)
php artisan --version
if errorlevel 1 exit /b 1
findstr /R /C:"^APP_KEY=$" ".env" >nul
if not errorlevel 1 (
    php artisan key:generate --force
    if errorlevel 1 exit /b 1
)
php artisan migrate --seed --force
if errorlevel 1 exit /b 1
php artisan route:list --except-vendor
if errorlevel 1 exit /b 1
echo.
echo Instalasi selesai. Buat admin: php artisan sekolah:admin admin
echo Jalankan MULAI-SEKOLAH.bat untuk membuka server dan penemuan Wi-Fi.

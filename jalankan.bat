@echo off
setlocal
cd /d "%~dp0"
set "PATH=%USERPROFILE%\.cargo\bin;C:\xampp\php;%PATH%"
set "LAYANAN=rust-service\target\release\pemantau.exe"

C:\xampp\mysql\bin\mysqladmin.exe -u root --connect-timeout=3 ping >nul 2>&1
if errorlevel 1 (
    echo MySQL XAMPP belum menyala. Nyalakan dulu, lalu jalankan file ini lagi.
    if exist C:\xampp\mysql_start_aman.bat echo Pakai C:\xampp\mysql_start_aman.bat
    pause
    exit /b 1
)

if not exist "%LAYANAN%" (
    echo Build layanan Rust, hanya sekali dan butuh beberapa menit...
    pushd rust-service
    cargo build --release
    popd
)
if not exist "%LAYANAN%" (
    echo Build Rust gagal. Lihat pesan di atas.
    pause
    exit /b 1
)

start "Layanan Rust" cmd /k "%LAYANAN%"
start "Laravel" /d web cmd /k php artisan serve --host=127.0.0.1 --port=8010
REM Membaca perangkat lewat SNMP untuk halaman Network Monitoring. Kalau sudah berjalan, jendela ini menutup sendiri.
start "Pemantauan SNMP (jangan ditutup)" /min /d web C:\xampp\php\php.exe artisan pantau:jaringan
ping -n 4 127.0.0.1 >nul
start "" http://127.0.0.1:8010

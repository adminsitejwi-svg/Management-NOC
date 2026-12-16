@echo off
REM Membagikan Management NOC lewat internet dengan ngrok (link https).
REM Link untuk pengguna ada di baris "Forwarding". Tutup jendela ini untuk berhenti berbagi.
REM Akun ngrok gratis hanya bisa satu link sekaligus: tutup dulu bagikan-internet.bat proyek lain.
setlocal
cd /d "%~dp0"
title Management NOC - dibagikan lewat internet
set "CEK=http://127.0.0.1:8011/up"
set "NGROK=C:\laragon\bin\ngrok\ngrok.exe"
if not exist "%NGROK%" set "NGROK=ngrok"

C:\xampp\mysql\bin\mysqladmin.exe -u root --connect-timeout=3 ping >nul 2>&1
if errorlevel 1 (
    echo MySQL XAMPP belum menyala. Nyalakan dulu, lalu jalankan file ini lagi.
    if exist C:\xampp\mysql_start_aman.bat echo Pakai C:\xampp\mysql_start_aman.bat
    pause
    exit /b 1
)

curl -s -f -o nul -m 5 http://127.0.0.1:4040/api/tunnels
if not errorlevel 1 (
    echo ngrok sudah berjalan di jendela lain. Tutup jendela itu dulu, lalu jalankan file ini lagi.
    pause
    exit /b 1
)

echo Menyiapkan pengaturan...
set "APP_ENV=production"
set "APP_DEBUG=false"
set "LOG_LEVEL=warning"
set "SESSION_SECURE_COOKIE=true"
set "APP_CONFIG_CACHE=bootstrap/cache/config-publik.php"
pushd web
C:\xampp\php\php.exe artisan config:cache
if errorlevel 1 (
    popd
    echo Pengaturan gagal disiapkan. Lihat pesan di atas.
    pause
    exit /b 1
)
popd

curl -s -f -o nul -m 10 %CEK%
if not errorlevel 1 goto bagikan
echo Menyalakan server...
start "Server Management NOC (jangan ditutup)" /min C:\xampp\apache\bin\httpd.exe -f "%~dp0server\apache.conf"
ping -n 4 127.0.0.1 >nul
curl -s -f -o nul -m 20 %CEK%
if errorlevel 1 (
    echo Server gagal menyala. Lihat web\storage\logs\apache-error.log
    pause
    exit /b 1
)

:bagikan
REM Membaca perangkat lewat SNMP untuk halaman Network Monitoring. Kalau sudah berjalan, jendela ini menutup sendiri.
start "Pemantauan SNMP (jangan ditutup)" /min /d web C:\xampp\php\php.exe artisan pantau:jaringan
"%NGROK%" http 127.0.0.1:8011
pause

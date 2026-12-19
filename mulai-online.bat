@echo off
cd /d "%~dp0"
if not exist "alat\cloudflared.exe" (
  echo File alat\cloudflared.exe belum ada.
  echo Unduh cloudflared-windows-amd64.exe dari https://github.com/cloudflare/cloudflared/releases
  echo lalu simpan di folder alat dengan nama cloudflared.exe
  pause
  exit /b 1
)
start "Sistem - jangan ditutup" "%~dp0mulai.bat"
echo Halaman panitia: http://localhost:8000/admin.php
echo Tunggu sekitar 10 detik, lalu buka menu QR presensi. QR memakai alamat internet secara otomatis.
echo Alamat berubah setiap kali dijalankan ulang. Tutup jendela ini untuk memutus akses internet.
echo.
:sambung
"alat\cloudflared.exe" tunnel --no-autoupdate --loglevel warn --metrics 127.0.0.1:20241 --url http://127.0.0.1:8000
echo.
echo Sambungan internet terputus. Mencoba lagi dalam 5 detik...
echo Setelah tersambung, alamatnya BARU. Muat ulang halaman QR presensi, lalu tampilkan QR yang baru.
ping -n 6 127.0.0.1 >nul
goto sambung

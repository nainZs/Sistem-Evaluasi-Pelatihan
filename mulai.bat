@echo off
setlocal
cd /d "%~dp0"
title Sistem Evaluasi Pelatihan - jangan ditutup

rem Cari PHP: di PATH dulu, lalu di tempat pemasangan yang umum.
set "PHP="
for /f "delims=" %%i in ('where php.exe 2^>nul') do if not defined PHP set "PHP=%%i"
if not defined PHP for %%i in ("C:\php\php.exe" "C:\xampp\php\php.exe" "D:\xampp\php\php.exe") do if not defined PHP if exist "%%~i" set "PHP=%%~i"
if not defined PHP for /d %%i in ("C:\laragon\bin\php\php*") do if exist "%%~i\php.exe" set "PHP=%%~i\php.exe"
if not defined PHP (
  echo PHP belum terpasang atau tidak ditemukan.
  echo Unduh PHP 8.3 dari https://windows.php.net/download lalu ekstrak ke C:\php
  echo Setelah itu jalankan mulai.bat lagi.
  pause
  exit /b 1
)

rem Aktifkan ekstensi yang belum menyala, tanpa mengubah php.ini.
for %%i in ("%PHP%") do set "EXT=%%~dpiext"
set "OPSI="
"%PHP%" -r "exit(extension_loaded('pdo_sqlite')?0:1);" >nul 2>nul || set "OPSI=-d extension=pdo_sqlite"
"%PHP%" -r "exit(extension_loaded('mbstring')?0:1);" >nul 2>nul || set "OPSI=%OPSI% -d extension=mbstring"
if defined OPSI if exist "%EXT%\php_pdo_sqlite.dll" set OPSI=-d "extension_dir=\"%EXT%\"" %OPSI%

"%PHP%" %OPSI% -r "exit(PHP_VERSION_ID>=80100&&extension_loaded('pdo_sqlite')&&extension_loaded('mbstring')?0:1);" >nul 2>nul
if errorlevel 1 goto belum

echo Halaman panitia: http://localhost:8000/admin.php
echo Tutup jendela ini untuk menghentikan sistem.
echo.
"%PHP%" %OPSI% -S 0.0.0.0:8000 -t public
echo.
echo Sistem berhenti. Jika tertulis "Failed to listen", port 8000 sedang dipakai.
echo Tutup jendela sistem yang lain, lalu jalankan lagi.
pause
exit /b

:belum
echo PHP ditemukan di %PHP%
echo tetapi belum bisa dipakai. Butuh PHP 8.1 atau lebih baru, dengan pdo_sqlite dan mbstring.
echo.
"%PHP%" -v
echo.
echo Cara termudah: unduh PHP 8.3 dari https://windows.php.net/download lalu ekstrak ke C:\php
pause
exit /b 1

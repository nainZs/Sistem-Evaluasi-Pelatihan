@echo off
cd /d "%~dp0"
echo Halaman panitia: http://localhost:8000/admin.php
echo Tutup jendela ini untuk menghentikan sistem.
php -d extension=pdo_sqlite -S 0.0.0.0:8000 -t public
pause

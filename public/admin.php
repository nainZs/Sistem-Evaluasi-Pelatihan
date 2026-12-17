<?php
// Sisi PANITIA. Sisi peserta ada di index.php.
require __DIR__ . '/../app/periksa.php';
require __DIR__ . '/../app/lib.php';
mulai_sesi();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], post('csrf')))
    gagal(400, 'Halaman sudah kedaluwarsa. Muat ulang halaman sebelumnya, lalu coba lagi.');
require __DIR__ . '/../app/admin.php';

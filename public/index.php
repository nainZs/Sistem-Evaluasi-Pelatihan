<?php
// Sisi PESERTA. Sisi panitia ada di admin.php.
require __DIR__ . '/../app/periksa.php';
require __DIR__ . '/../app/lib.php';
if (isset($_GET['p'])) ke('admin.php?' . http_build_query($_GET)); // tautan lama
mulai_sesi();
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'], post('csrf')))
    gagal(400, 'Halaman sudah kedaluwarsa. Muat ulang halaman sebelumnya, lalu coba lagi.');
if (isset($_GET['k'])) require __DIR__ . '/../app/peserta.php';
halaman('Presensi', '<section class="kartu"><h1>Selamat datang</h1><p>Scan QR dari panitia untuk mengisi presensi dan mengerjakan tes.</p></section>'
    . (di_laptop() ? '<p class="tengah"><a href="admin.php">Buka halaman panitia</a></p>' : ''));

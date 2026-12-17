<?php
// Memeriksa PHP sebelum kode lain dimuat. Ditulis dengan gaya lama supaya tetap terbaca oleh PHP versi lama.
$kurang = array();
if (PHP_VERSION_ID < 80100) $kurang[] = 'PHP di komputer ini versi ' . PHP_VERSION . '. Sistem ini butuh PHP 8.1 atau lebih baru (disarankan 8.3).';
foreach (array('pdo_sqlite', 'mbstring') as $e) if (!extension_loaded($e)) $kurang[] = 'Ekstensi ' . $e . ' belum aktif.';
if ($kurang) {
    $ini = php_ini_loaded_file();
    http_response_code(500);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>PHP belum siap</title><link rel="stylesheet" href="gaya.css"><body class="peserta"><main><section class="kartu"><h1>PHP belum siap</h1><ul><li>' . implode('</li><li>', $kurang) . '</li></ul>';
    if (PHP_SAPI === 'cli-server') echo '<p><b>Cara termudah:</b> tutup jendela PHP yang sedang berjalan, lalu klik dua kali <b>mulai.bat</b>. Ekstensinya diaktifkan otomatis.</p>';
    echo '<p><b>Cara lain:</b> ' . ($ini ? 'buka <code>' . (PHP_SAPI === 'cli-server' ? htmlspecialchars($ini) : 'php.ini') . '</code>' : 'salin <code>php.ini-development</code> menjadi <code>php.ini</code> di folder PHP')
        . ', hapus tanda titik koma di depan <code>extension=pdo_sqlite</code> dan <code>extension=mbstring</code>, lalu jalankan ulang.</p></section></main></body></html>';
    exit;
}

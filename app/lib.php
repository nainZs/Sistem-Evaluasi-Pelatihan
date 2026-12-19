<?php
// Fungsi bersama: database, sesi, keamanan, dan tampilan.
date_default_timezone_set('Asia/Jakarta');
const DATA = __DIR__ . '/../data';
const TES = ['pretest' => 'Pretest', 'posttest' => 'Posttest'];
// Tahap yang bisa dibuka menurut jam, urut sesuai jalannya acara.
const BERJADWAL = ['presensi' => 'Presensi pagi', 'pretest' => 'Pretest', 'siang' => 'Presensi siang', 'posttest' => 'Posttest'];

// Rincian kesalahan ditulis ke log, bukan ditampilkan ke peserta.
ini_set('display_errors', '0');
ini_set('log_errors', '1');
set_exception_handler(function (Throwable $e): void {
    error_log((string)$e);
    if (!headers_sent()) { http_response_code(500); header('Content-Type: text/html; charset=utf-8'); }
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Maaf</title><link rel="stylesheet" href="gaya.css"><body class="peserta"><main><section class="kartu"><h1>Maaf, ada gangguan</h1><p>Coba muat ulang halaman ini. Jika masih muncul, hubungi panitia.</p></section></main></body></html>';
});

function db(): PDO {
    static $db;
    if ($db) return $db;
    $db = new PDO('sqlite:' . DATA . '/database.sqlite', null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_TIMEOUT => 10,
    ]);
    $db->exec('PRAGMA foreign_keys = ON');
    $db->exec("
    CREATE TABLE IF NOT EXISTS admin (id INTEGER PRIMARY KEY CHECK (id = 1), sandi TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS kegiatan (
        id INTEGER PRIMARY KEY, kode TEXT UNIQUE NOT NULL, nama TEXT NOT NULL, tanggal TEXT NOT NULL, lokasi TEXT NOT NULL,
        presensi INTEGER NOT NULL DEFAULT 1, pretest INTEGER NOT NULL DEFAULT 0, posttest INTEGER NOT NULL DEFAULT 0);
    CREATE TABLE IF NOT EXISTS pertanyaan (
        id INTEGER PRIMARY KEY, kegiatan_id INTEGER NOT NULL REFERENCES kegiatan ON DELETE CASCADE,
        untuk TEXT NOT NULL, jenis TEXT NOT NULL, teks TEXT NOT NULL, opsi TEXT NOT NULL DEFAULT '[]', kunci INTEGER);
    CREATE TABLE IF NOT EXISTS peserta (
        id INTEGER PRIMARY KEY, kegiatan_id INTEGER NOT NULL REFERENCES kegiatan ON DELETE CASCADE,
        nama TEXT NOT NULL, instansi TEXT NOT NULL, hp TEXT NOT NULL, hadir TEXT NOT NULL, UNIQUE (kegiatan_id, hp));
    CREATE TABLE IF NOT EXISTS pengerjaan (
        id INTEGER PRIMARY KEY, peserta_id INTEGER NOT NULL REFERENCES peserta ON DELETE CASCADE,
        tes TEXT NOT NULL, nilai REAL, selesai TEXT NOT NULL, UNIQUE (peserta_id, tes));
    CREATE TABLE IF NOT EXISTS jawaban (
        pengerjaan_id INTEGER NOT NULL REFERENCES pengerjaan ON DELETE CASCADE,
        pertanyaan_id INTEGER NOT NULL REFERENCES pertanyaan ON DELETE CASCADE,
        isi TEXT NOT NULL, PRIMARY KEY (pengerjaan_id, pertanyaan_id));
    ");
    // Versi 1: banyak jenis soal. Soal lama diubah ke bentuk baru tanpa mengubah jawaban dan nilai.
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 1) {
        $db->exec('BEGIN IMMEDIATE');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 1) {
            $db->exec("ALTER TABLE pertanyaan ADD COLUMN ket TEXT NOT NULL DEFAULT '';
                ALTER TABLE pertanyaan ADD COLUMN benar TEXT NOT NULL DEFAULT '[]';
                ALTER TABLE pertanyaan ADD COLUMN wajib INTEGER NOT NULL DEFAULT 1;
                ALTER TABLE pertanyaan ADD COLUMN poin REAL NOT NULL DEFAULT 1;
                ALTER TABLE pertanyaan ADD COLUMN urutan INTEGER NOT NULL DEFAULT 0;
                UPDATE pertanyaan SET urutan = id;
                UPDATE pertanyaan SET benar = '[' || kunci || ']' WHERE jenis = 'pilihan' AND kunci IS NOT NULL;
                UPDATE pertanyaan SET jenis = 'paragraf' WHERE jenis = 'isian';");
            $db->prepare("UPDATE pertanyaan SET opsi = ? WHERE jenis = 'skala'")->execute([json_encode(['min' => 1, 'max' => 5, 'kiri' => 'Sangat tidak setuju', 'kanan' => 'Sangat setuju'])]);
            $db->exec('PRAGMA user_version = 1');
        }
        $db->exec('COMMIT');
    }
    // Versi 2: jadwal tes. Nilai kolom pretest/posttest: 0 ditutup, 1 dibuka, 2 mengikuti jam.
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 2) {
        $db->exec('BEGIN IMMEDIATE');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 2) {
            foreach (['pretest_mulai', 'pretest_sampai', 'posttest_mulai', 'posttest_sampai'] as $c) $db->exec("ALTER TABLE kegiatan ADD COLUMN $c TEXT NOT NULL DEFAULT ''");
            $db->exec('PRAGMA user_version = 2');
        }
        $db->exec('COMMIT');
    }
    // Versi 3: acak urutan pilihan, dan tanggal tersendiri untuk tiap tes (kegiatan lebih dari satu hari).
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 3) {
        $db->exec('BEGIN IMMEDIATE');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 3) {
            $db->exec("ALTER TABLE pertanyaan ADD COLUMN acak INTEGER NOT NULL DEFAULT 0;
                ALTER TABLE kegiatan ADD COLUMN pretest_tgl TEXT NOT NULL DEFAULT '';
                ALTER TABLE kegiatan ADD COLUMN posttest_tgl TEXT NOT NULL DEFAULT '';
                PRAGMA user_version = 3;");
        }
        $db->exec('COMMIT');
    }
    // Versi 4: sertifikat
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 4) {
        $db->exec('BEGIN IMMEDIATE');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 4) {
            $db->exec("ALTER TABLE kegiatan ADD COLUMN sertifikat INTEGER NOT NULL DEFAULT 0;
                ALTER TABLE kegiatan ADD COLUMN srt TEXT NOT NULL DEFAULT '{}';
                ALTER TABLE peserta ADD COLUMN no_sertifikat INTEGER;
                PRAGMA user_version = 4;");
        }
        $db->exec('COMMIT');
    }
    // Versi 5: presensi siang. peserta.hadir = waktu mendaftar; pagi = 0 jika baru datang saat presensi siang.
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 5) {
        $db->exec('BEGIN IMMEDIATE');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 5) {
            $db->exec("ALTER TABLE kegiatan ADD COLUMN siang INTEGER NOT NULL DEFAULT 0;
                ALTER TABLE kegiatan ADD COLUMN siang_tgl TEXT NOT NULL DEFAULT '';
                ALTER TABLE kegiatan ADD COLUMN siang_mulai TEXT NOT NULL DEFAULT '';
                ALTER TABLE kegiatan ADD COLUMN siang_sampai TEXT NOT NULL DEFAULT '';
                ALTER TABLE peserta ADD COLUMN pagi INTEGER NOT NULL DEFAULT 1;
                ALTER TABLE peserta ADD COLUMN siang TEXT NOT NULL DEFAULT '';
                PRAGMA user_version = 5;");
        }
        $db->exec('COMMIT');
    }
    // Versi 6: presensi pagi juga bisa dibuka menurut jam.
    if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 6) {
        $db->exec('BEGIN IMMEDIATE');
        if ((int)$db->query('PRAGMA user_version')->fetchColumn() < 6) {
            $db->exec("ALTER TABLE kegiatan ADD COLUMN presensi_tgl TEXT NOT NULL DEFAULT '';
                ALTER TABLE kegiatan ADD COLUMN presensi_mulai TEXT NOT NULL DEFAULT '';
                ALTER TABLE kegiatan ADD COLUMN presensi_sampai TEXT NOT NULL DEFAULT '';
                PRAGMA user_version = 6;");
        }
        $db->exec('COMMIT');
    }
    return $db;
}
function q(string $sql, array $p = []): PDOStatement { $s = db()->prepare($sql); $s->execute($p); return $s; }
function satu(string $sql, array $p = []): ?array { return q($sql, $p)->fetch() ?: null; }
function semua(string $sql, array $p = []): array { return q($sql, $p)->fetchAll(); }

function mulai_sesi(): void {
    $dir = DATA . '/sesi';
    if (!is_dir($dir)) mkdir($dir, 0700, true);
    ini_set('session.gc_maxlifetime', '43200'); // 12 jam, cukup untuk satu hari kegiatan
    session_save_path($dir);
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => !empty($_SERVER['HTTPS'])]);
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(16));
}
function h($s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function csrf(): string { return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">'; }
function post(string $k): string { $v = $_POST[$k] ?? ''; return is_string($v) ? trim(mb_scrub($v, 'UTF-8')) : ''; }
function ke(string $url): never { header('Location: ' . $url, true, 303); exit; }
function pesan(string $t, string $j = 'ok'): void { $_SESSION['pesan'] = [$j, $t]; }
function gagal(int $kode, string $t): never {
    http_response_code($kode);
    halaman('Maaf', '<section class="kartu"><h1>Maaf</h1><p>' . h($t) . '</p></section>');
}
function angka($n): string { return $n === null ? '-' : rtrim(rtrim(number_format((float)$n, 1, ',', '.'), '0'), ','); }

function ikon(string $n): string {
    $d = [
        'dashboard' => '<path d="M4 4h7v7H4zM13 4h7v4h-7zM13 10h7v10h-7zM4 13h7v7H4z"/>',
        'kegiatan' => '<path d="M4 6h16v14H4zM4 10h16M8 3v5M16 3v5"/>',
        'peserta' => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-4 3-6 6.5-6s6.5 2 6.5 6M16 5a3.5 3.5 0 010 6.500M18 14.500c2.300.8 3.500 2.800 3.500 5.500"/>',
        'pretest' => '<path d="M6 3h9l4 4v14H6zM9 11h7M9 15h5"/>',
        'posttest' => '<path d="M6 3h9l4 4v14H6zM9 14l2.500 2.500L16 11.500"/>',
        'qr' => '<path d="M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h2v2h-2zM18 18h2v2h-2zM18 14h2M14 20h2"/>',
        'gembok' => '<path d="M5 11h14v10H5zM8 11V7a4 4 0 018 0v4"/>',
        'lokasi' => '<path d="M12 21c4.500-5 7-8.300 7-11.500a7 7 0 10-14 0C5 12.700 7.500 16 12 21z"/><circle cx="12" cy="9.500" r="2.500"/>',
        'sertifikat' => '<path d="M4 4h16v11H4zM8 8h8M8 11h4"/><circle cx="16" cy="15" r="2.500"/><path d="M14.500 17v4l1.500-1 1.500 1v-4"/>',
        'centang' => '<path d="M5 12.500l4.500 4.500L19 7.500"/>',
        'ringkasan' => '<path d="M4 20h16M7 20v-7M12 20V6M17 20v-10"/>',
    ][$n];
    return '<svg class="ikon" viewBox="0 0 24 24" aria-hidden="true">' . $d . '</svg>';
}
/** Penunjuk tahap untuk peserta. $kini: presensi, pretest, atau posttest. */
function tahapan(string $kini): string {
    $r = '<ol class="langkah">'; $lewat = true;
    foreach (['presensi' => 'Presensi'] + TES as $t => $label) {
        if ($t === $kini) $lewat = false;
        $r .= '<li' . ($t === $kini ? ' class="kini" aria-current="step"' : ($lewat ? ' class="lewat"' : '')) . '>' . $label . '</li>';
    }
    return $r . '</ol>';
}
function halaman(string $judul, string $isi, bool $admin = false, string $aktif = '', ?array $k = null): never {
    $p = $_SESSION['pesan'] ?? null;
    unset($_SESSION['pesan']);
    header('Content-Type: text/html; charset=utf-8');
    header('X-Frame-Options: DENY');
    echo '<!doctype html><html lang="id"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>'
        . h($judul) . '</title><link rel="icon" href="ikon.svg" type="image/svg+xml"><link rel="stylesheet" href="gaya.css?v=27"><body class="' . ($admin ? 'admin' : 'peserta' . ($aktif !== '' ? ' ' . $aktif : '')) . '">';
    if ($admin) {
        $menu = fn(string $n, string $u, string $t) => '<a href="' . h($u) . '"' . ($aktif === $n ? ' aria-current="page"' : '') . '>' . ikon($n) . $t . '</a>';
        echo '<aside><div class="merek">' . ikon('posttest') . '<span>Pengabdian<small>Halaman panitia</small></span></div><nav aria-label="Menu">' . $menu('dashboard', '?p=admin', 'Dashboard') . $menu('kegiatan', '?p=daftar', 'Kegiatan');
        if ($k) {
            $u = '?p=kegiatan&id=' . $k['id'];
            echo '<p>' . h($k['nama']) . '</p>' . $menu('qr', '?p=qr&id=' . $k['id'], 'QR presensi') . $menu('ringkasan', $u, 'Ringkasan') . $menu('pretest', $u . '&b=soal', 'Soal') . $menu('peserta', $u . '&b=peserta', 'Peserta dan nilai') . $menu('sertifikat', '?p=sertifikat&id=' . $k['id'], 'Sertifikat');
        }
        echo '</nav></aside><div class="isi"><header><b>' . h($judul) . '</b><span class="redup">' . ['Minggu', 'Senin', 'Selasa', 'Rabu', 'Kamis', 'Jumat', 'Sabtu'][(int)date('w')] . ', ' . tanggal('today') . '</span>' . (di_laptop() ? '' : '<form method="post" action="?p=keluar">' . csrf() . '<button class="tautan">Keluar</button></form>') . '</header>';
    }
    if (!$admin && $aktif !== 'masuk') echo '<div class="sampul"><div class="merek">' . ikon('posttest') . '<span>Pengabdian<small>Presensi dan tes pelatihan</small></span></div></div>';
    echo '<main>';
    if ($p) echo '<p role="status" class="pesan ' . $p[0] . '">' . h($p[1]) . '</p>';
    // Klik di mana saja pada kotak tanggal atau jam langsung membuka pilihannya, tidak harus tepat di ikonnya
    $pemilih = '<script>document.addEventListener("click",e=>{if(e.target.matches("input[type=date],input[type=time]"))try{e.target.showPicker()}catch(_){}})</script>';
    echo $isi . '</main>' . ($admin ? '</div>' . $pemilih : '') . '</body></html>';
    exit;
}

/** Tanggal tes; kosong berarti sama dengan tanggal kegiatan. */
function tgl_tes(array $k, string $t): string { return $k[$t . '_tgl'] ?: $k['tanggal']; }
/** N-Gain = (posttest - pretest) / (100 - pretest). Null jika tidak bisa dihitung. */
function n_gain($pre, $post): ?float { return $pre === null || $post === null || $pre >= 100 ? null : ($post - $pre) / (100 - $pre); }
function teks_gain(?float $g): string { return $g === null ? '-' : number_format($g, 2, ',', ''); }
function kategori_gain(?float $g): string { return $g === null ? '' : ($g >= 0.7 ? 'tinggi' : ($g >= 0.3 ? 'sedang' : 'rendah')); }

/** Keadaan tes atau presensi saat ini: 'buka', 'belum' (jadwalnya belum mulai), 'lewat' (jadwalnya habis), atau 'tutup'. */
function keadaan_tes(array $k, string $t): string {
    if ((int)$k[$t] !== 2) return $k[$t] ? 'buka' : 'tutup';
    $kini = date('Y-m-d H:i');
    if ($kini < tgl_tes($k, $t) . ' ' . $k[$t . '_mulai']) return 'belum';
    return $k[$t . '_sampai'] !== '' && $kini >= tgl_tes($k, $t) . ' ' . $k[$t . '_sampai'] ? 'lewat' : 'buka';
}
const BULAN = ['', 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
function tanggal(string $t): string { $d = strtotime($t); return date('j', $d) . ' ' . BULAN[(int)date('n', $d)] . ' ' . date('Y', $d); }
/** 0812..., 812..., 62812..., dan +62 0812... dianggap nomor yang sama. */
function rapikan_hp(string $hp): string { return '0' . ltrim(preg_replace('/^0*62/', '', preg_replace('/\D/', '', $hp)), '0'); }
/** Nama dianggap sama walau gelar, tanda baca, atau huruf besarnya ditulis berbeda. */
function nama_cocok(string $a, string $b): bool {
    $a = preg_replace('/[^\p{L}]/u', '', mb_strtolower($a)); $b = preg_replace('/[^\p{L}]/u', '', mb_strtolower($b));
    if ($a === $b) return $a !== '';
    [$pendek, $panjang] = mb_strlen($a) < mb_strlen($b) ? [$a, $b] : [$b, $a];
    return mb_strlen($pendek) >= 4 && str_starts_with($panjang, $pendek);
}
/** Huruf awal dari dua kata pertama nama, tanpa gelar depan seperti Dr. atau Drs. */
function inisial(string $nama): string {
    $kata = array_values(array_filter(preg_split('/\s+/u', explode(',', $nama)[0]), fn($k) => preg_match('/^\p{L}/u', $k) && !str_contains($k, '.')));
    return mb_strtoupper(implode('', array_map(fn($k) => mb_substr($k, 0, 1), array_slice($kata ?: [$nama], 0, 2))));
}
function jam(string $j): string { return str_replace(':', '.', $j); }

/** Benar jika dibuka langsung di laptop yang menjalankan mulai.bat. Di hosting selalu salah, jadi kata sandi tetap dipakai. */
function di_laptop(): bool {
    return PHP_SAPI === 'cli-server'
        && in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true)
        && preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $_SERVER['HTTP_HOST'] ?? '')
        && !isset($_SERVER['HTTP_X_FORWARDED_FOR']) && !isset($_SERVER['HTTP_CF_CONNECTING_IP']);
}

/** Benar jika cloudflared menyala tetapi sambungannya putus, misalnya setelah laptop tidur. */
function internet_putus(): bool {
    $r = @file_get_contents('http://127.0.0.1:20241/ready', false, stream_context_create(['http' => ['timeout' => 1, 'ignore_errors' => true]]));
    return $r !== false && (json_decode($r, true)['readyConnections'] ?? 0) < 1;
}

/** Alamat yang bisa dibuka HP. localhost diganti IP laptop di jaringan Wi-Fi. */
function alamat_dasar(): string {
    // Jika mulai-online.bat menyala, pakai alamat internetnya. cloudflared melaporkannya hanya di laptop ini.
    if (di_laptop()) {
        $t = json_decode((string)@file_get_contents('http://127.0.0.1:20241/quicktunnel', false, stream_context_create(['http' => ['timeout' => 1]])), true);
        if (preg_match('/^[a-z0-9-]+\.trycloudflare\.com$/', $t['hostname'] ?? '') && !internet_putus()) return 'https://' . $t['hostname'] . '/';
    }
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    if (preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $host, $m)) {
        // Soket UDP hanya dipakai untuk membaca IP lokal; tidak ada data yang dikirim.
        $s = @stream_socket_client('udp://8.8.8.8:53', $e, $es, 1);
        if ($s) $host = explode(':', stream_socket_get_name($s, false))[0] . ($m[2] ?? '');
    }
    $dir = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'])), '/');
    // Lewat Cloudflare Tunnel, PHP menerima http walau pengunjung memakai https.
    $https = !empty($_SERVER['HTTPS']) || (PHP_SAPI === 'cli-server' && ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    return ($https ? 'https' : 'http') . '://' . $host . $dir . '/';
}

// ===== Soal: jenis, jawaban, dan penilaian =====
const JENIS = [
    'pilihan' => 'Pilihan ganda', 'centang' => 'Kotak centang', 'dropdown' => 'Dropdown', 'singkat' => 'Jawaban singkat',
    'paragraf' => 'Paragraf', 'skala' => 'Skala linear', 'rating' => 'Rating bintang', 'teks' => 'Judul dan keterangan',
];
const BERPILIHAN = ['pilihan', 'centang', 'dropdown'];

/** Ambil soal satu kegiatan, urut, dengan opsi dan kunci sudah berbentuk array. */
function ambil_soal(int $kegiatan, ?string $tes = null): array {
    $r = $tes ? semua("SELECT * FROM pertanyaan WHERE kegiatan_id = ? AND untuk IN ('keduanya', ?) ORDER BY urutan, id", [$kegiatan, $tes])
              : semua('SELECT * FROM pertanyaan WHERE kegiatan_id = ? ORDER BY urutan, id', [$kegiatan]);
    foreach ($r as &$s) { $s['opsi'] = json_decode($s['opsi'], true); $s['benar'] = json_decode($s['benar'], true); }
    return $r;
}
function dinilai(array $s): bool { return in_array($s['jenis'], BERPILIHAN, true) && $s['benar'] && $s['poin'] > 0; }

/** Isi yang siap disimpan, null jika kosong, false jika tidak sah. */
function baca_jawaban(array $s, mixed $v): string|null|false {
    if ($s['jenis'] === 'centang') {
        if ($v === null || $v === []) return null;
        if (!is_array($v)) return false;
        foreach ($v as $x) if (!is_string($x) || !ctype_digit($x) || !isset($s['opsi'][(int)$x])) return false;
        $v = array_values(array_unique(array_map('intval', $v)));
        sort($v);
        return json_encode($v);
    }
    if ($v === null) return null;
    if (!is_string($v)) return false;
    $v = trim($v);
    if ($v === '') return null;
    $sah = match ($s['jenis']) {
        'pilihan', 'dropdown' => ctype_digit($v) && isset($s['opsi'][(int)$v]),
        'skala', 'rating' => ctype_digit($v) && $v >= $s['opsi']['min'] && $v <= $s['opsi']['max'],
        'singkat' => mb_strlen($v) <= 300,
        'paragraf' => mb_strlen($v) <= 5000,
        default => false,
    };
    return $sah ? $v : false;
}
/** Kotak centang benar hanya jika semua pilihan yang tepat dicentang dan tidak ada yang salah. */
function jawaban_benar(array $s, ?string $v): bool {
    if ($v === null) return false;
    return $s['jenis'] === 'centang' ? json_decode($v, true) === $s['benar'] : in_array((int)$v, $s['benar'], true);
}
function teks_jawaban(array $s, string $v): string {
    return match ($s['jenis']) {
        'pilihan', 'dropdown' => $s['opsi'][(int)$v] ?? '',
        'centang' => implode(', ', array_map(fn($i) => $s['opsi'][$i] ?? '', json_decode($v, true))),
        default => $v,
    };
}

/** Pertanyaan dalam bentuk formulir, dipakai peserta dan pratinjau panitia. */
function tampil_soal(array $soal, array $isian = [], string $benih = ''): string {
    $r = ''; $no = 0;
    // Urutan acak tetap sama untuk peserta yang sama. Nomor pilihan tidak berubah, jadi penilaian tidak terpengaruh.
    $urut = function (array $s) use ($benih): array {
        $o = $s['opsi'];
        if ($s['acak']) uksort($o, fn($a, $b) => strcmp(md5("$benih/{$s['id']}/$a"), md5("$benih/{$s['id']}/$b")));
        return $o;
    };
    foreach ($soal as $s) {
        $ket = $s['ket'] !== '' ? '<p class="redup">' . nl2br(h($s['ket'])) . '</p>' : '';
        if ($s['jenis'] === 'teks') { $r .= '<section class="kartu sub"><h2>' . nl2br(h($s['teks'])) . '</h2>' . $ket . '</section>'; continue; }
        $no++;
        $n = 'j[' . $s['id'] . ']';
        $lama = $isian[$s['id']] ?? '';
        $w = $s['wajib'] ? ' required' : '';
        $attr = 'name="' . $n . '"' . $w . ' aria-label="Jawaban nomor ' . $no . '"';
        $val = ' value="' . h(is_string($lama) ? $lama : '') . '"';
        $r .= '<fieldset><legend><span class="nomor">' . $no . '</span><span>' . nl2br(h($s['teks'])) . ($s['wajib'] ? '&nbsp;<span class="wajib" title="Wajib diisi">*</span>' : '') . '</span></legend>' . $ket;
        switch ($s['jenis']) {
            case 'singkat': $r .= "<input $attr maxlength=\"300\"$val>"; break;
            case 'paragraf': $r .= "<textarea $attr rows=\"4\" maxlength=\"5000\">" . h(is_string($lama) ? $lama : '') . '</textarea>'; break;
            case 'dropdown':
                $r .= "<select $attr><option value=\"\">Pilih jawaban</option>";
                foreach ($urut($s) as $i => $t) $r .= '<option value="' . $i . '"' . ($lama === (string)$i ? ' selected' : '') . '>' . h($t) . '</option>';
                $r .= '</select>'; break;
            case 'rating':
                $r .= '<div class="skala rating">';
                for ($i = 1; $i <= $s['opsi']['max']; $i++) $r .= '<label class="opsi"><span aria-hidden="true">★</span><input type="radio" name="' . $n . '" value="' . $i . '"' . $w . ($lama === (string)$i ? ' checked' : '') . '>' . $i . '</label>';
                $r .= '</div>'; break;
            case 'skala':
                $o = $s['opsi'];
                $r .= '<div class="skala">';
                for ($i = $o['min']; $i <= $o['max']; $i++) $r .= '<label class="opsi"><input type="radio" name="' . $n . '" value="' . $i . '"' . $w . ($lama === (string)$i ? ' checked' : '') . '>' . $i . '</label>';
                $r .= '</div><div class="ujung redup"><span>' . h($o['kiri']) . '</span><span>' . h($o['kanan']) . '</span></div>'; break;
            default:
                $c = $s['jenis'] === 'centang';
                if ($c) $r .= '<p class="redup">Boleh memilih lebih dari satu.</p>';
                foreach ($urut($s) as $i => $t) $r .= '<label class="opsi"><input type="' . ($c ? 'checkbox' : 'radio') . '" name="' . $n . ($c ? '[]' : '') . '" value="' . $i . '"' . ($c ? '' : $w)
                    . (($c ? is_array($lama) && in_array((string)$i, $lama, true) : $lama === (string)$i) ? ' checked' : '') . '>' . h($t) . '</label>';
        }
        $r .= '</fieldset>';
    }
    return $r;
}

/** Periksa soal kiriman editor. Mengembalikan baris siap simpan, atau pesan kesalahan. */
function periksa_soal(mixed $d, int $no): array|string {
    $x = "Pertanyaan ke-$no: ";
    if (!is_array($d)) return $x . 'data tidak terbaca.';
    $str = fn(string $k, int $max) => is_string($d[$k] ?? null) ? mb_substr(trim($d[$k]), 0, $max) : '';
    $jenis = $str('jenis', 20); $untuk = $str('untuk', 20); $teks = $str('teks', 2000);
    if (!isset(JENIS[$jenis]) || !in_array($untuk, ['keduanya', 'pretest', 'posttest'], true)) return $x . 'jenis tidak dikenal.';
    if ($teks === '') return $x . 'teksnya masih kosong.';
    $opsi = $benar = [];
    if (in_array($jenis, BERPILIHAN, true)) {
        $asal = is_array($d['opsi'] ?? null) ? array_values($d['opsi']) : [];
        $kunci = is_array($d['benar'] ?? null) ? $d['benar'] : [];
        foreach ($asal as $i => $o) {
            $o = is_string($o) ? mb_substr(trim($o), 0, 500) : '';
            if ($o === '') continue;
            if (in_array($o, $opsi, true)) return $x . 'ada pilihan yang sama: "' . $o . '".';
            if (in_array($i, $kunci, true)) $benar[] = count($opsi);
            $opsi[] = $o;
        }
        if (count($opsi) < 2) return $x . 'butuh minimal 2 pilihan jawaban.';
        if (count($opsi) > 50) return $x . 'maksimal 50 pilihan jawaban.';
        if ($jenis !== 'centang') $benar = array_slice($benar, 0, 1);
    } elseif ($jenis === 'skala') {
        $min = (int)($d['min'] ?? 1); $max = (int)($d['max'] ?? 5);
        if (!in_array($min, [0, 1], true) || $max < 2 || $max > 10) return $x . 'rentang skala tidak sah.';
        $opsi = ['min' => $min, 'max' => $max, 'kiri' => $str('kiri', 60), 'kanan' => $str('kanan', 60)];
    }
    if ($jenis === 'rating') $opsi = ['min' => 1, 'max' => 5, 'kiri' => '', 'kanan' => ''];
    $poin = is_numeric($d['poin'] ?? null) ? (float)$d['poin'] : 1;
    if ($poin < 0 || $poin > 1000) return $x . 'poin harus 0 sampai 1000.';
    return [$untuk, $jenis, $teks, $str('ket', 2000), json_encode($opsi, JSON_UNESCAPED_UNICODE), json_encode($benar), empty($d['wajib']) ? 0 : 1, $poin, $no, empty($d['acak']) || !in_array($jenis, BERPILIHAN, true) ? 0 : 1];
}

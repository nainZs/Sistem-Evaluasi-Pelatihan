<?php
// Halaman admin: daftar kegiatan, soal, QR, hasil, dan unduhan CSV.
$p = is_string($_GET['p'] ?? null) ? $_GET['p'] : 'admin';
$kirim = $_SERVER['REQUEST_METHOD'] === 'POST';

// --- Tautan khusus: admin.php?masuk=KODE langsung masuk tanpa kata sandi.
// data/tautan-panitia.txt menyimpan hash kodenya. Hapus berkas itu untuk mencabut semua akses lewat tautan.
$tautan = is_file(DATA . '/tautan-panitia.txt') ? trim((string)file_get_contents(DATA . '/tautan-panitia.txt')) : '';
if (is_string($_GET['masuk'] ?? null)) {
    if (strlen($tautan) === 64 && hash_equals($tautan, hash('sha256', $_GET['masuk']))) { session_regenerate_id(true); $_SESSION['admin'] = $tautan; }
    ke('admin.php');
}
if (is_string($_SESSION['admin'] ?? null) && $_SESSION['admin'] !== $tautan) unset($_SESSION['admin']);

// --- Akses: di laptop panitia langsung terbuka, dari perangkat lain perlu kata sandi ---
if (!di_laptop() && empty($_SESSION['admin'])) {
    $admin = satu('SELECT * FROM admin');
    if (!$admin && PHP_SAPI === 'cli-server') gagal(403, 'Halaman panitia hanya bisa dibuka di laptop panitia. Peserta cukup scan QR presensi.');
    $salah = '';
    if ($kirim) {
        $sandi = is_string($_POST['sandi'] ?? null) ? $_POST['sandi'] : '';
        if (!$admin && strlen($sandi) < 8) $salah = 'Kata sandi minimal 8 karakter.';
        elseif ($admin && !password_verify($sandi, $admin['sandi'])) { sleep(1); $salah = 'Kata sandi salah.'; }
        else {
            if (!$admin) q('INSERT INTO admin VALUES (1, ?)', [password_hash($sandi, PASSWORD_DEFAULT)]);
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
            ke('?p=admin');
        }
    }
    halaman('Masuk admin', '<div class="gerbang"><div class="panel">' . ikon('posttest') . '<b>Pengabdian</b><p>Presensi, pretest, dan posttest dalam satu tempat.</p></div><section><h1>' . ($admin ? 'Masuk admin' : 'Buat kata sandi admin') . '</h1>'
        . '<p class="redup">' . ($admin ? 'Khusus panitia. Peserta cukup scan QR presensi.' : 'Dipakai panitia untuk mengelola soal dan melihat hasil. Minimal 8 karakter.') . '</p>'
        . ($salah ? '<p class="pesan salah" role="alert">' . $salah . '</p>' : '') . '<form method="post" action="?p=admin">' . csrf()
        . '<label>Kata sandi<input type="password" name="sandi" required autofocus autocomplete="' . ($admin ? 'current' : 'new') . '-password"></label><button>' . ($admin ? 'Masuk' : 'Simpan dan masuk') . '</button></form></section></div>', false, 'masuk');
}
if ($p === 'keluar' && $kirim) { unset($_SESSION['admin']); session_regenerate_id(true); ke('?p=admin'); }

// --- Dashboard ---
if ($p === 'admin') {
    $jml = satu("SELECT (SELECT COUNT(*) FROM kegiatan) kegiatan, (SELECT COUNT(*) FROM peserta) peserta,
        (SELECT COUNT(*) FROM pengerjaan WHERE tes = 'pretest') pretest, (SELECT COUNT(*) FROM pengerjaan WHERE tes = 'posttest') posttest");
    $isi = '<div class="kotak4">';
    foreach (['kegiatan' => 'Kegiatan', 'peserta' => 'Peserta hadir', 'pretest' => 'Pretest terisi', 'posttest' => 'Posttest terisi'] as $n => $t)
        $isi .= '<section class="stat s-' . $n . '">' . ikon($n) . '<div>' . $t . '<b>' . number_format($jml[$n], 0, ',', '.') . '</b></div></section>';
    $isi .= '</div><div class="kolom2"><div>';

    // Kalender kegiatan
    $bln = DateTime::createFromFormat('!Y-m', is_string($_GET['bln'] ?? null) ? $_GET['bln'] : '') ?: new DateTime('first day of this month midnight');
    $pilih = is_string($_GET['tgl'] ?? null) && preg_match('/^' . $bln->format('Y-m') . '-(\d\d)$/', $_GET['tgl'], $m) && $m[1] >= 1 && $m[1] <= $bln->format('t') ? $_GET['tgl'] : ($bln->format('Y-m') === date('Y-m') ? date('Y-m-d') : '');
    $acara = [];
    foreach (semua('SELECT id, nama, tanggal FROM kegiatan WHERE tanggal LIKE ? ORDER BY id', [$bln->format('Y-m') . '-%']) as $a) $acara[$a['tanggal']][] = $a;
    $geser = fn(string $g) => '?p=admin&amp;bln=' . (clone $bln)->modify($g)->format('Y-m');
    $isi .= '<section class="kartu" id="kalender"><h2>Kalender kegiatan</h2><div class="bulan"><a href="' . $geser('-1 month') . '" aria-label="Bulan sebelumnya">&lsaquo;</a><b>' . BULAN[(int)$bln->format('n')] . ' ' . $bln->format('Y') . '</b><a href="' . $geser('+1 month') . '" aria-label="Bulan berikutnya">&rsaquo;</a></div><table class="kalender"><tr>';
    foreach (['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'] as $n) $isi .= '<th scope="col">' . $n . '</th>';
    $isi .= '</tr><tr>' . str_repeat('<td></td>', $awal = (int)$bln->format('w'));
    for ($d = 1, $n = (int)$bln->format('t'); $d <= $n; $d++) {
        if ($d > 1 && ($d + $awal - 1) % 7 === 0) $isi .= '</tr><tr>';
        $t = $bln->format('Y-m-') . sprintf('%02d', $d);
        $kls = trim((isset($acara[$t]) ? 'ada' : '') . ($t === date('Y-m-d') ? ' kini' : '') . ($t === $pilih ? ' dipilih' : ''));
        $isi .= '<td><a class="' . $kls . '" href="?p=admin&amp;bln=' . $bln->format('Y-m') . '&amp;tgl=' . $t . '#kalender"' . ($t === $pilih ? ' aria-current="date"' : '') . '>' . $d . '</a></td>';
    }
    $isi .= '</tr></table><p class="redup ket"><i class="titik hijau"></i>Ada kegiatan <i class="titik kuning"></i>Hari ini</p>';
    if ($pilih !== '') {
        $isi .= '<div class="di-tanggal"><b>' . (int)substr($pilih, 8) . ' ' . BULAN[(int)$bln->format('n')] . ' ' . $bln->format('Y') . '</b>';
        foreach ($acara[$pilih] ?? [] as $a) $isi .= '<a href="?p=kegiatan&amp;id=' . $a['id'] . '">' . h($a['nama']) . '</a>';
        $isi .= (isset($acara[$pilih]) ? '' : '<span class="redup">Tidak ada kegiatan.</span>') . '</div>';
    }
    $isi .= '</section>';

    $isi .= '</div><div>';

    // Grafik rata-rata: hanya peserta yang punya kedua nilai, sama dengan halaman ringkasan.
    $g = array_reverse(semua("SELECT k.id, k.nama, AVG(a.nilai) pretest, AVG(b.nilai) posttest, COUNT(*) n FROM kegiatan k JOIN peserta s ON s.kegiatan_id = k.id
        JOIN pengerjaan a ON a.peserta_id = s.id AND a.tes = 'pretest' AND a.nilai IS NOT NULL
        JOIN pengerjaan b ON b.peserta_id = s.id AND b.tes = 'posttest' AND b.nilai IS NOT NULL GROUP BY k.id ORDER BY k.tanggal DESC, k.id DESC LIMIT 4"));
    $isi .= '<section class="kartu"><h2>Rata-rata nilai</h2>';
    if ($g) {
        $isi .= '<p class="redup ket"><i class="titik ungu"></i>Pretest <i class="titik hijau"></i>Posttest</p><div class="grafik"><div class="sumbu" aria-hidden="true"><span>100</span><span>75</span><span>50</span><span>25</span><span>0</span></div><div class="batang">';
        foreach ($g as $x) {
            $isi .= '<div class="grup"><div>';
            foreach (TES as $t => $label) $isi .= '<span class="b-' . $t . '" tabindex="0" style="height:' . round($x[$t], 1) . '%" aria-label="' . $label . ' ' . h($x['nama']) . ': ' . angka($x[$t]) . '"><em>' . angka($x[$t]) . '</em><small>' . $label . ', ' . $x['n'] . ' peserta</small></span>';
            $isi .= '</div><a href="?p=kegiatan&amp;id=' . $x['id'] . '" title="' . h($x['nama']) . '">' . h($x['nama']) . '</a></div>';
        }
        $isi .= '</div></div>';
    } else $isi .= '<p>Grafik muncul setelah ada peserta yang mengerjakan pretest dan posttest.</p>';
    $isi .= '</section>';

    $baru = semua('SELECT k.*, (SELECT COUNT(*) FROM peserta WHERE kegiatan_id = k.id) jml FROM kegiatan k ORDER BY id DESC LIMIT 4');
    $isi .= '<section class="kartu"><div class="judul"><h2>Kegiatan terbaru</h2><a class="pil" href="?p=daftar">Lihat semua</a></div>';
    foreach ($baru as $d) $isi .= '<div class="tahap baris-kegiatan"><span><a href="?p=kegiatan&amp;id=' . $d['id'] . '"><b>' . h($d['nama']) . '</b></a><br><span class="redup">' . tanggal($d['tanggal']) . ' · ' . h($d['lokasi']) . '</span></span><span class="status">' . $d['jml'] . ' peserta</span></div>';
    $isi .= ($baru ? '' : '<p>Belum ada kegiatan.</p><a class="tombol" href="?p=daftar">Buat kegiatan</a>');
    halaman('Dashboard', $isi . '</section></div></div>', true, 'dashboard');
}

// --- Daftar kegiatan ---
if ($p === 'daftar') {
    if ($kirim) {
        $tgl = DateTime::createFromFormat('!Y-m-d', post('tanggal'));
        if (post('nama') === '' || post('lokasi') === '' || !$tgl) { pesan('Lengkapi nama, tanggal, dan lokasi.', 'salah'); ke('?p=daftar'); }
        q('INSERT INTO kegiatan (kode,nama,tanggal,lokasi) VALUES (?,?,?,?)', [bin2hex(random_bytes(5)), mb_substr(post('nama'), 0, 200), $tgl->format('Y-m-d'), mb_substr(post('lokasi'), 0, 200)]);
        ke('?p=kegiatan&id=' . db()->lastInsertId());
    }
    $form = fn(bool $buka) => '<details class="kartu"' . ($buka ? ' open' : '') . '><summary>Buat kegiatan baru</summary><form method="post">' . csrf()
        . '<label>Nama kegiatan<input name="nama" required maxlength="200"></label><div class="baris"><label>Tanggal<input type="date" name="tanggal" required value="' . date('Y-m-d') . '"></label><label>Lokasi<input name="lokasi" required maxlength="200"></label></div><button>Buat kegiatan</button></form></details>';
    $daftar = semua('SELECT k.*, (SELECT COUNT(*) FROM peserta WHERE kegiatan_id = k.id) jml FROM kegiatan k ORDER BY tanggal DESC, id DESC');
    $isi = '<section class="kartu"><h2>Semua kegiatan</h2>';
    foreach ($daftar as $d) $isi .= '<div class="tahap baris-kegiatan"><span><a href="?p=kegiatan&amp;id=' . $d['id'] . '"><b>' . h($d['nama']) . '</b></a><br><span class="redup">' . tanggal($d['tanggal']) . ' · ' . h($d['lokasi']) . '</span></span><span class="status">' . $d['jml'] . ' peserta</span></div>';
    $isi .= ($daftar ? '' : '<p>Belum ada kegiatan.</p>') . '</section>';
    halaman('Kegiatan', $form(!$daftar) . $isi, true, 'kegiatan');
}

$k = satu('SELECT * FROM kegiatan WHERE id = ?', [(int)($_GET['id'] ?? 0)]);
if (!$k) gagal(404, 'Halaman tidak ditemukan.');
$bagian = in_array($_GET['b'] ?? '', ['soal', 'peserta'], true) ? $_GET['b'] : 'ringkasan';
$url = '?p=kegiatan&id=' . $k['id'] . ($bagian === 'ringkasan' ? '' : '&b=' . $bagian);
$uh = h($url);
$terkunci = (bool)satu('SELECT 1 FROM pengerjaan g JOIN peserta s ON s.id = g.peserta_id WHERE s.kegiatan_id = ?', [$k['id']]);
$peserta = semua("SELECT s.*, a.nilai pre, b.nilai post, a.id pre_id, b.id post_id FROM peserta s
    LEFT JOIN pengerjaan a ON a.peserta_id = s.id AND a.tes = 'pretest'
    LEFT JOIN pengerjaan b ON b.peserta_id = s.id AND b.tes = 'posttest' WHERE s.kegiatan_id = ? ORDER BY s.hadir, s.id", [$k['id']]);

// --- QR: pengaturan untuk panitia, dan layar terpisah yang dilihat peserta ---
if ($p === 'qr' || $p === 'layar') {
    $alamat = alamat_dasar() . '?k=' . $k['kode'];
    if (is_string($_GET['alamat'] ?? null) && preg_match('~^https?://\S{1,300}$~', $_GET['alamat'])) $alamat = $_GET['alamat'];
    $gambar = '<div id="qr"></div><script src="qrcode.js"></script><script>
        function gambar(t) { const q = qrcode(0, "M"); q.addData(t); q.make(); document.getElementById("qr").innerHTML = q.createSvgTag({scalable: true, margin: 4}); }
        gambar(' . json_encode($alamat, JSON_HEX_TAG | JSON_HEX_AMP) . ');</script>';
    if ($p === 'layar') halaman('Presensi ' . $k['nama'], '<section class="kartu tengah layar"><h1>' . h($k['nama']) . '</h1><p class="redup">' . tanggal($k['tanggal']) . ' · ' . h($k['lokasi']) . '</p>' . $gambar
        . '<h2>Scan QR ini untuk presensi</h2><p>Buka kamera HP, arahkan ke QR, lalu isi daftar hadir.</p><p class="redup">' . h($alamat) . '</p></section>', false, 'layar-qr');
    $putus = di_laptop() && internet_putus() ? '<p class="pesan salah" role="alert">Alamat internet terputus, biasanya karena laptop sempat tidur. Tutup jendela mulai-online.bat, jalankan lagi, lalu bagikan QR yang baru. QR di bawah hanya bisa dibuka dari WiFi yang sama.</p>'
        : (di_laptop() && str_starts_with($alamat, 'http://') ? '<p class="pesan salah" role="alert">QR ini hanya bisa dibuka dari WiFi yang sama dengan laptop. Supaya bisa dibuka dari internet mana pun, jalankan mulai-online.bat, tunggu sekitar 10 detik, lalu muat ulang halaman ini.</p>' : '');
    halaman('QR presensi', $putus . '<section class="kartu"><h1>' . h($k['nama']) . '</h1><p>Tampilkan layar ini di proyektor, atau cetak dan tempel di pintu masuk. Layarnya terpisah dan tidak memuat menu panitia.</p><form method="get" target="_blank" class="qr-atur"><input type="hidden" name="p" value="layar"><input type="hidden" name="id" value="' . $k['id'] . '">' . $gambar
        . '<div><button>Tampilkan ke peserta</button><details><summary>Ubah alamat QR</summary><label>Alamat halaman peserta<input name="alamat" type="url" value="' . h($alamat) . '" oninput="gambar(this.value)"></label><p class="redup">HP peserta harus bisa membuka alamat ini. Alamat https bisa dibuka dari jaringan mana pun. Alamat berupa angka hanya bisa dibuka dari jaringan yang sama dengan laptop.</p></details></div></form></section>', true, 'qr', $k);
}

// --- Sertifikat ---
if ($p === 'sertifikat') {
    require __DIR__ . '/sertifikat.php';
    if (isset($_GET['peserta'])) {
        $s = satu('SELECT * FROM peserta WHERE id = ? AND kegiatan_id = ?', [(int)$_GET['peserta'], $k['id']]);
        if (!$s) gagal(404, 'Peserta tidak ditemukan.');
        sertifikat_peserta($k, $s, false);
    }
    if (isset($_GET['contoh'])) kirim_sertifikat($k, 'Nama Peserta, S.Pd.', 'Asal Sekolah', 1, false);
    if ($kirim) {
        $d = [];
        foreach (SRT as $n => $_) $d[$n] = mb_substr(preg_replace('/\s+/u', ' ', post($n)), 0, 200);
        $aktif = isset($_POST['aktif']) ? 1 : 0;
        q('UPDATE kegiatan SET srt = ?, sertifikat = ? WHERE id = ?', [json_encode($d, JSON_UNESCAPED_UNICODE), $aktif, $k['id']]);
        pesan('Pengaturan sertifikat disimpan.' . ($aktif && $d['penandatangan'] === '' ? ' Nama penandatangan masih kosong.' : ''));
        ke('?p=sertifikat&id=' . $k['id']);
    }
    $d = isian_sertifikat($k);
    $isian = fn(string $n, string $label, string $contoh, string $ket = '') => '<label>' . $label . '<input name="' . $n . '" maxlength="200" value="' . h($d[$n]) . '" placeholder="' . h($contoh) . '">' . ($ket ? '<small class="redup">' . $ket . '</small>' : '') . '</label>';
    halaman('Sertifikat', '<div class="kolom2"><section class="kartu"><h2>Sertifikat otomatis</h2><p>Sertifikat dibuat sendiri untuk setiap peserta setelah posttest dikirim. Nama dan asal sekolah diambil dari presensi, jadi panitia tidak perlu mengetik nama.</p><form method="post">' . csrf()
        . '<label class="saklar besar"><input type="checkbox" name="aktif"' . ($k['sertifikat'] ? ' checked' : '') . '> Peserta boleh mengunduh setelah mengirim posttest</label>'
        . '<details class="isi-srt"><summary>Teks yang sama untuk semua peserta</summary><p class="redup">Cukup diisi sekali. Semuanya boleh dikosongkan.</p>'
        . $isian('penyelenggara', 'Penyelenggara', 'Contoh: Tim Pengabdian Universitas ...')
        . $isian('tanggal', 'Tanggal pelaksanaan', 'Contoh: 21 dan 22 Desember 2026', 'Kosongkan untuk memakai tanggal kegiatan.')
        . $isian('keterangan', 'Keterangan tambahan', 'Contoh: setara 16 jam pelajaran')
        . $isian('nomor', 'Format nomor', 'Contoh: {no}/PkM/XII/2026', 'Tulisan {no} diganti nomor urut. Kosongkan jika tanpa nomor.')
        . $isian('tempat', 'Tempat dan tanggal tanda tangan', 'Contoh: Yogyakarta, 22 Desember 2026')
        . $isian('jabatan', 'Jabatan penandatangan', 'Contoh: Ketua Tim Pengabdian') . $isian('penandatangan', 'Nama penandatangan', 'Nama lengkap dan gelar') . $isian('nip', 'NIP, NIDN, atau NIY', 'Contoh: NIDN 0000000000') . '</details>'
        . '<button>Simpan</button></form></section><section class="kartu"><h2>Contoh hasil</h2><p class="redup">Klik Simpan dulu untuk melihat perubahan terbaru.</p><iframe class="pratinjau-pdf" title="Contoh sertifikat" src="?p=sertifikat&amp;id=' . $k['id'] . '&amp;contoh=1#toolbar=0&amp;navpanes=0&amp;view=FitH"></iframe><p><a target="_blank" href="?p=sertifikat&amp;id=' . $k['id'] . '&amp;contoh=1">Buka contoh di tab baru</a></p></section></div>', true, 'sertifikat', $k);
}

// --- Unduh CSV (dibuka dengan Excel) ---
if ($p === 'unduh') {
    $soal = array_filter(ambil_soal($k['id']), fn($s) => $s['jenis'] !== 'teks');
    $jwb = [];
    foreach (semua('SELECT j.* FROM jawaban j JOIN pertanyaan t ON t.id = j.pertanyaan_id WHERE t.kegiatan_id = ?', [$k['id']]) as $j) $jwb[$j['pengerjaan_id']][$j['pertanyaan_id']] = $j['isi'];
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="hasil-' . $k['tanggal'] . '-' . $k['id'] . '.csv"');
    $f = fopen('php://output', 'w');
    fwrite($f, "\xEF\xBB\xBF");
    // Angka berawalan 0 (nomor HP) ditulis ="0812..." agar Excel menampilkannya utuh tanpa tanda kutip.
    // Isian lain yang berawalan = + - @ diberi tanda kutip agar Excel tidak menjalankannya sebagai rumus.
    $tulis = fn(array $b) => fputcsv($f, array_map(fn($v) => preg_match('/^0\d+$/', (string)$v) ? '="' . $v . '"'
        : (preg_match('/^([=+\-@\t\r]|0\d)/', (string)$v) && !preg_match('/^-\d+(,\d+)?$/', (string)$v) ? "'" . $v : $v), $b), ';', '"', '');
    $kolom = [];
    foreach (TES as $t => $label) foreach ($soal as $s) if (in_array($s['untuk'], ['keduanya', $t])) $kolom[] = [$t, $label, $s];
    $tulis([...['No', 'Nama', 'Asal sekolah', 'Nomor HP', 'Presensi pagi', 'Presensi siang', 'Nilai pretest', 'Nilai posttest', 'N-Gain'], ...array_map(fn($c) => $c[1] . ': ' . $c[2]['teks'], $kolom)]);
    foreach ($peserta as $i => $s) {
        $b = [$i + 1, $s['nama'], $s['instansi'], $s['hp'], $s['pagi'] ? $s['hadir'] : '', $s['siang'], $s['pre'] === null ? '' : angka($s['pre']), $s['post'] === null ? '' : angka($s['post']), ($g = n_gain($s['pre'], $s['post'])) === null ? '' : teks_gain($g)];
        foreach ($kolom as [$t, , $x]) {
            $v = $jwb[$s[$t === 'pretest' ? 'pre_id' : 'post_id']][$x['id']] ?? '';
            $b[] = $v === '' ? '' : teks_jawaban($x, $v);
        }
        $tulis($b);
    }
    exit;
}
// --- Editor soal: bentuk data untuk browser, dan penyimpanan ---
$untuk_editor = fn() => array_map(fn($s) => ['id' => $s['id'], 'untuk' => $s['untuk'], 'jenis' => $s['jenis'], 'teks' => $s['teks'], 'ket' => $s['ket'], 'wajib' => (bool)$s['wajib'], 'acak' => (bool)$s['acak'], 'poin' => $s['poin'],
    'benar' => $s['benar'], 'opsi' => isset($s['opsi']['max']) ? [] : $s['opsi']] + (isset($s['opsi']['max']) ? $s['opsi'] : []), ambil_soal($k['id']));
$versi = fn() => md5(json_encode($untuk_editor()));
if ($p === 'simpan_soal' && $kirim) {
    $balas = function (array $d): never { header('Content-Type: application/json'); echo json_encode($d, JSON_UNESCAPED_UNICODE); exit; };
    $d = json_decode(post('soal'), true);
    if (!is_array($d) || count($d) > 200) $balas(['salah' => 'Data soal tidak terbaca atau lebih dari 200 pertanyaan.']);
    $baris = [];
    foreach (array_values($d) as $i => $x) {
        $b = periksa_soal($x, $i + 1);
        if (is_string($b)) $balas(['salah' => $b, 'ke' => $i]);
        $baris[] = [is_int($x['id'] ?? null) ? $x['id'] : 0, $b];
    }
    db()->exec('BEGIN IMMEDIATE');
    if (satu('SELECT 1 FROM pengerjaan g JOIN peserta s ON s.id = g.peserta_id WHERE s.kegiatan_id = ?', [$k['id']])) { db()->exec('ROLLBACK'); $balas(['salah' => 'Soal terkunci karena sudah ada jawaban masuk.']); }
    if (post('versi') !== $versi()) { db()->exec('ROLLBACK'); $balas(['salah' => 'Soal sudah diubah di tab lain. Muat ulang halaman ini.']); }
    $punya = array_column(ambil_soal($k['id']), 'id');
    foreach (array_diff($punya, array_column($baris, 0)) as $id) q('DELETE FROM pertanyaan WHERE id = ?', [$id]);
    foreach ($baris as [$id, $b]) {
        if (in_array($id, $punya, true)) q('UPDATE pertanyaan SET untuk=?,jenis=?,teks=?,ket=?,opsi=?,benar=?,wajib=?,poin=?,urutan=?,acak=? WHERE id=?', [...$b, $id]);
        else q('INSERT INTO pertanyaan (untuk,jenis,teks,ket,opsi,benar,wajib,poin,urutan,acak,kegiatan_id) VALUES (?,?,?,?,?,?,?,?,?,?,?)', [...$b, $k['id']]);
    }
    db()->exec('COMMIT');
    $balas(['soal' => $untuk_editor(), 'versi' => $versi()]);
}
if ($p === 'pratinjau') {
    $tes = ($_GET['tes'] ?? '') === 'posttest' ? 'posttest' : 'pretest';
    $soal = ambil_soal($k['id'], $tes);
    halaman('Pratinjau ' . TES[$tes], '<p class="pesan">Pratinjau untuk panitia. Jawaban di sini tidak disimpan. <a href="?p=kegiatan&amp;id=' . $k['id'] . '&amp;b=soal">Kembali ke editor</a></p><section class="kartu"><h1>' . TES[$tes] . '</h1><p class="redup">' . h($k['nama']) . '</p></section>'
        . ($soal ? tampil_soal($soal, [], 'pratinjau') : '<section class="kartu"><p>Belum ada soal untuk ' . TES[$tes] . '.</p></section>'));
}
if ($p !== 'kegiatan') gagal(404, 'Halaman tidak ditemukan.');

// --- Aksi pada kegiatan ---
if ($kirim) {
    $aksi = post('aksi');
    if ($aksi === 'buka' && in_array($t = post('tahap'), ['presensi', 'pretest', 'siang', 'posttest'], true)) q("UPDATE kegiatan SET $t = ? WHERE id = ?", [keadaan_tes($k, $t) === 'buka' ? 0 : 1, $k['id']]);
    elseif ($aksi === 'jadwal' && isset(BERJADWAL[$t = post('tahap')])) {
        $a = post('mulai'); $b = post('sampai'); $tgl = DateTime::createFromFormat('!Y-m-d', post('tgl')); $pola = '/^([01]\d|2[0-3]):[0-5]\d$/';
        if (!$tgl) pesan('Isi tanggal dengan benar.', 'salah');
        elseif (!preg_match($pola, $a) || ($b !== '' && !preg_match($pola, $b))) pesan('Isi jam mulai dengan benar.', 'salah');
        elseif ($b !== '' && $b <= $a) pesan('Jam selesai harus setelah jam mulai.', 'salah');
        else { q("UPDATE kegiatan SET $t = 2, {$t}_tgl = ?, {$t}_mulai = ?, {$t}_sampai = ? WHERE id = ?", [$tgl->format('Y-m-d') === $k['tanggal'] ? '' : $tgl->format('Y-m-d'), $a, $b, $k['id']]); pesan('Jadwal ' . strtolower(BERJADWAL[$t]) . ' dipakai.'); }
    }
    elseif ($aksi === 'hapus_peserta') { q('DELETE FROM peserta WHERE id = ? AND kegiatan_id = ?', [(int)post('peserta'), $k['id']]); pesan('Peserta dan jawabannya dihapus.'); }
    elseif ($aksi === 'ubah_nama') {
        $n = preg_replace('/\s+/u', ' ', post('nama'));
        if (!preg_match('/\p{L}/u', $n) || mb_strlen($n) > 150) pesan('Nama belum benar.', 'salah');
        else { q('UPDATE peserta SET nama = ? WHERE id = ? AND kegiatan_id = ?', [$n, (int)post('peserta'), $k['id']]); pesan('Nama peserta diubah.'); }
    }
    elseif ($aksi === 'hapus_kegiatan') { q('DELETE FROM kegiatan WHERE id = ?', [$k['id']]); pesan('Kegiatan dihapus.'); ke('?p=daftar'); }
    elseif ($aksi === 'salin') {
        db()->beginTransaction();
        q('INSERT INTO kegiatan (kode,nama,tanggal,lokasi,srt) VALUES (?,?,?,?,?)', [bin2hex(random_bytes(5)), 'Salinan ' . $k['nama'], date('Y-m-d'), $k['lokasi'], $k['srt']]);
        $baru = (int)db()->lastInsertId();
        q('INSERT INTO pertanyaan (kegiatan_id,untuk,jenis,teks,ket,opsi,benar,wajib,poin,urutan,acak) SELECT ?,untuk,jenis,teks,ket,opsi,benar,wajib,poin,urutan,acak FROM pertanyaan WHERE kegiatan_id = ?', [$baru, $k['id']]);
        db()->commit();
        pesan('Semua soal disalin ke kegiatan baru dan bisa diubah.');
        ke('?p=kegiatan&id=' . $baru . '&b=soal');
    }
    elseif ($aksi === 'nama') {
        $tgl = DateTime::createFromFormat('!Y-m-d', post('tanggal'));
        if (post('nama') === '' || post('lokasi') === '' || !$tgl) pesan('Lengkapi nama, tanggal, dan lokasi.', 'salah');
        else { q('UPDATE kegiatan SET nama=?, tanggal=?, lokasi=? WHERE id=?', [mb_substr(post('nama'), 0, 200), $tgl->format('Y-m-d'), mb_substr(post('lokasi'), 0, 200), $k['id']]); pesan('Data kegiatan disimpan.'); }
    }
    ke($url);
}

// --- Tampilan kegiatan ---
$aksi = fn(string $a, string $isi, string $tanya = '') => '<form method="post" action="' . $uh . '"' . ($tanya ? ' onsubmit="return confirm(\'' . $tanya . '\')"' : '') . '>' . csrf() . '<input type="hidden" name="aksi" value="' . $a . '">' . $isi . '</form>';
if ($bagian === 'ringkasan') {
$isi = '<section class="kartu"><h1>' . h($k['nama']) . '</h1><p class="redup">' . tanggal($k['tanggal']) . ' · ' . h($k['lokasi']) . '</p>'
    . '<p class="baris"><a class="tombol" href="?p=qr&amp;id=' . $k['id'] . '">Tampilkan QR</a><a class="tombol kedua" target="_blank" href="./?k=' . $k['kode'] . '">Buka halaman peserta</a></p>';
foreach (BERJADWAL as $t => $label) {
    $st = keadaan_tes($k, $t);
    $rentang = $k[$t] == 2 ? 'pukul ' . jam($k[$t . '_mulai']) . ($k[$t . '_sampai'] !== '' ? ' sampai ' . jam($k[$t . '_sampai']) : '') . ', ' . tanggal(tgl_tes($k, $t)) : '';
    $isi .= '<div class="tahap"><div><b>' . $label . '</b> <span class="status st-' . $st . '">' . ['buka' => 'Dibuka', 'tutup' => 'Ditutup', 'belum' => 'Terkunci, belum waktunya', 'lewat' => 'Waktu habis'][$st] . '</span>' . '<br><span class="redup">' . ($rentang ? 'Jadwal ' . $rentang : 'Belum dijadwalkan') . '</span>' . '</div><div class="tombol-tahap">';
    $isi .= '<button type="button" class="kedua atur" aria-expanded="false" aria-controls="jadwal-' . $t . '" onclick="const f=document.getElementById(this.getAttribute(\'aria-controls\'));f.hidden=!f.hidden;this.setAttribute(\'aria-expanded\',!f.hidden)">' . ikon('kegiatan') . ($rentang ? 'Ubah jadwal' : 'Atur jadwal') . '</button>';
    $isi .= $aksi('buka', '<input type="hidden" name="tahap" value="' . $t . '"><button class="' . ($st === 'buka' ? 'kedua' : 'utama') . '">' . ($st === 'buka' ? 'Tutup ' : 'Buka ') . strtolower(strtok($label, ' ')) . '</button>') . '</div>';
    $isi .= '<div class="form-jadwal" id="jadwal-' . $t . '" hidden><p><b>Jadwal ' . strtolower($label) . '</b><br>Terkunci sampai jam mulai, lalu terbuka sendiri.</p>' . $aksi('jadwal', '<input type="hidden" name="tahap" value="' . $t . '"><div class="baris"><label>Tanggal<input type="date" name="tgl" required value="' . h(tgl_tes($k, $t)) . '"></label><label>Mulai<input type="time" name="mulai" required value="' . h($k[$t . '_mulai']) . '"></label><label>Selesai (boleh kosong)<input type="time" name="sampai" value="' . h($k[$t . '_sampai']) . '"></label></div><button>Simpan jadwal</button>') . '</div>';
    $isi .= '</div>';
}
$isi .= '</section>';

$rata = fn(array $x) => $x ? array_sum($x) / count($x) : null;
$pasangan = array_filter($peserta, fn($s) => $s['pre'] !== null && $s['post'] !== null);
$pre = $rata(array_column($pasangan, 'pre')); $post = $rata(array_column($pasangan, 'post'));
$gain = $rata(array_filter(array_map(fn($s) => n_gain($s['pre'], $s['post']), $pasangan), fn($g) => $g !== null));
$isi .= '<section class="kartu"><h2>Hasil</h2><div class="angka"><span><b>' . count($peserta) . '</b>peserta</span><span><b>' . angka($pre) . '</b>rata-rata pretest</span><span><b>' . angka($post) . '</b>rata-rata posttest</span><span><b>' . ($pasangan ? ($post > $pre ? '+' : '') . angka($post - $pre) : '-') . '</b>perubahan</span><span><b>' . teks_gain($gain) . '</b>N-Gain' . ($gain === null ? '' : ' (' . kategori_gain($gain) . ')') . '</span></div>'
    . '<p class="redup">Rata-rata dihitung dari ' . count($pasangan) . ' peserta yang punya nilai pretest dan posttest. N-Gain adalah rata-rata N-Gain tiap peserta: tinggi mulai 0,70, sedang 0,30 sampai 0,69, rendah di bawah 0,30.</p></section>';
// Rekap pertanyaan skala dan rating: rata-rata tiap butir
$skala = [];
foreach (semua("SELECT t.id, t.teks, g.tes, AVG(CAST(j.isi AS REAL)) r FROM jawaban j JOIN pertanyaan t ON t.id = j.pertanyaan_id JOIN pengerjaan g ON g.id = j.pengerjaan_id
    WHERE t.kegiatan_id = ? AND t.jenis IN ('skala', 'rating') GROUP BY t.id, g.tes ORDER BY t.urutan, t.id", [$k['id']]) as $x) $skala[$x['id']] = ['teks' => $x['teks'], $x['tes'] => $x['r']] + ($skala[$x['id']] ?? []);
if ($skala) {
    $dua = fn($n) => $n === null ? '-' : number_format($n, 2, ',', '');
    $isi .= '<section class="kartu"><h2>Rata-rata skala</h2><div class="gulir"><table class="nilai"><tr><th>Pernyataan<th class="n">Pretest<th class="n">Posttest</tr>';
    foreach ($skala as $x) $isi .= '<tr><td>' . h($x['teks']) . '<td class="n">' . $dua($x['pretest'] ?? null) . '<td class="n">' . $dua($x['posttest'] ?? null) . '</tr>';
    $isi .= '</table></div></section>';
}
$isi .= '<details class="kartu"><summary>Ubah nama, tanggal, atau lokasi</summary>' . $aksi('nama', '<label>Nama kegiatan<input name="nama" required maxlength="200" value="' . h($k['nama']) . '"></label><div class="baris"><label>Tanggal<input type="date" name="tanggal" required value="' . h($k['tanggal']) . '"></label><label>Lokasi<input name="lokasi" required maxlength="200" value="' . h($k['lokasi']) . '"></label></div><button>Simpan</button>') . '</details>';
$isi .= $aksi('hapus_kegiatan', '<button class="tautan hapus">Hapus kegiatan ini</button>', 'Hapus kegiatan beserta semua peserta, soal, dan jawaban? Tindakan ini tidak bisa dibatalkan.');
halaman('Ringkasan', $isi, true, 'ringkasan', $k);
}

if ($bagian === 'peserta') {
$sel = fn($id, $n) => !$id ? '<span class="redup">Belum</span>' : ($n === null ? 'Terisi' : '<b>' . angka($n) . '</b>');
$isi = '<section class="kartu" id="hidup"><div class="judul"><div><h2>' . h($k['nama']) . '</h2><span class="redup">' . count($peserta) . ' peserta · hadir pagi ' . count(array_filter($peserta, fn($s) => $s['pagi'])) . ' · hadir siang ' . count(array_filter($peserta, fn($s) => $s['siang'] !== '')) . ' · diperbarui otomatis</span></div>' . ($peserta ? '<a class="tombol" href="?p=unduh&amp;id=' . $k['id'] . '">Unduh untuk Excel</a>' : '') . '</div>';
if ($peserta) {
    $isi .= '<div class="gulir"><table class="nilai"><tr><th>No<th>Nama<th>Asal sekolah<th>Pagi<th>Siang<th class="n">Pretest<th class="n">Posttest<th class="n">N-Gain<th></tr>';
    foreach ($peserta as $i => $s) $isi .= '<tr><td>' . ($i + 1) . '<td>' . h($s['nama']) . '<td>' . h($s['instansi']) . '<td>' . ($s['pagi'] ? date('H.i', strtotime($s['hadir'])) : '-') . '<td>' . ($s['siang'] !== '' ? date('H.i', strtotime($s['siang'])) : '-')
        . '<td class="n">' . $sel($s['pre_id'], $s['pre']) . '<td class="n">' . $sel($s['post_id'], $s['post']) . '<td class="n">' . teks_gain(n_gain($s['pre'], $s['post']))
        . '<td class="aksi-baris">' . ($s['post_id'] ? '<a target="_blank" href="?p=sertifikat&amp;id=' . $k['id'] . '&amp;peserta=' . $s['id'] . '">Sertifikat</a>' : '')
        . $aksi('ubah_nama', '<input type="hidden" name="peserta" value="' . $s['id'] . '"><input type="hidden" name="nama" value="' . h($s['nama']) . '"><button class="tautan" onclick="const n=prompt(\'Nama peserta\',this.form.nama.value);if(n===null)return false;this.form.nama.value=n">Ubah nama</button>')
        . $aksi('hapus_peserta', '<input type="hidden" name="peserta" value="' . $s['id'] . '"><button class="tautan hapus">Hapus</button>', 'Hapus peserta ini beserta semua jawabannya?') . '</tr>';
    $isi .= '</table></div>';
} else $isi .= '<p>Belum ada yang presensi. Tampilkan QR supaya peserta bisa mulai mengisi.</p>';
$isi .= '</section><script>
// Ambil daftar terbaru tiap 5 detik tanpa memuat ulang seluruh halaman.
setInterval(async () => {
  const lama = document.getElementById("hidup");
  if (document.hidden || lama.contains(document.activeElement)) return;
  try {
    const r = await fetch(location.href, {cache: "no-store"});
    const baru = new DOMParser().parseFromString(await r.text(), "text/html").getElementById("hidup");
    if (baru && baru.innerHTML !== lama.innerHTML) lama.innerHTML = baru.innerHTML;
  } catch {}
}, 5000);</script>';
halaman('Peserta dan nilai', $isi, true, 'peserta', $k);
}

$pj = '?p=pratinjau&amp;id=' . $k['id'] . '&amp;tes=';
$salin = fn(string $t) => $aksi('salin', '<button class="kedua">' . $t . '</button>');
$isi = '<section class="kartu kepala-editor"><h1>' . h($k['nama']) . '</h1><div class="baris"><a class="tombol kedua" target="_blank" href="' . $pj . 'pretest">Pratinjau pretest</a><a class="tombol kedua" target="_blank" href="' . $pj . 'posttest">Pratinjau posttest</a>' . $salin($terkunci ? 'Salin agar bisa diubah' : 'Salin ke kegiatan baru') . '</div>'
    . ($terkunci ? '<p class="pesan info">Soal terkunci karena sudah ada jawaban masuk, supaya semua nilai tetap bisa dibandingkan. Klik "Salin agar bisa diubah" untuk memakai soal ini di kegiatan baru.</p>' : '') . '</section>'
    . '<div id="editor" data-kunci="' . ($terkunci ? 1 : 0) . '" data-simpan="?p=simpan_soal&amp;id=' . $k['id'] . '" data-csrf="' . $_SESSION['csrf'] . '"></div>'
    . '<script type="application/json" id="data-soal">' . json_encode(['soal' => $untuk_editor(), 'versi' => $versi(), 'jenis' => JENIS], JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) . '</script><script src="editor.js?v=6"></script>';
halaman('Soal', $isi, true, 'pretest', $k);

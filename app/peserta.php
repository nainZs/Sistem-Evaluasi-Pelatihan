<?php
// Halaman peserta: ?k=KODE, dan ?k=KODE&tes=pretest|posttest
$k = satu('SELECT * FROM kegiatan WHERE kode = ?', [is_string($_GET['k']) ? $_GET['k'] : '']);
if (!$k) gagal(404, 'Kegiatan tidak ditemukan. Scan ulang QR dari panitia.');
$url = '?k=' . $k['kode'];
// Nomor HP ikut dicocokkan karena id peserta yang dihapus bisa terpakai lagi oleh pendaftar berikutnya.
$ingat = $_SESSION['peserta'][$k['id']] ?? null;
$saya = is_array($ingat) ? satu('SELECT * FROM peserta WHERE id = ? AND hp = ? AND kegiatan_id = ?', [...$ingat, $k['id']]) : null;
$kirim = $_SERVER['REQUEST_METHOD'] === 'POST';
$kepala = '<h1>' . h($k['nama']) . '</h1><p class="redup">' . h(tanggal($k['tanggal'])) . ' · ' . h($k['lokasi']) . '</p>';

if ($kirim && post('aksi') === 'ganti') {
    unset($_SESSION['peserta'][$k['id']], $_SESSION['mulai'][$k['id']]);
    ke($url);
}

$siang = keadaan_tes($k, 'siang');
if (!$saya) {
    $pagi = keadaan_tes($k, 'presensi');
    $terima = $pagi === 'buka' || $siang === 'buka';
    $salah = '';
    if ($kirim) {
        $nama = preg_replace('/\s+/u', ' ', post('nama'));
        $instansi = post('instansi');
        $hp = rapikan_hp(post('hp'));
        $ada = satu('SELECT * FROM peserta WHERE kegiatan_id = ? AND hp = ?', [$k['id'], $hp]);
        if (!preg_match('/\p{L}/u', $nama) || $instansi === '' || mb_strlen($nama . $instansi) > 300) $salah = 'Isi nama dan asal sekolah.';
        elseif (!preg_match('/^0\d{8,13}$/', $hp)) $salah = 'Nomor HP belum benar. Contoh: 081234567890.';
        elseif ($ada && !nama_cocok($ada['nama'], $nama)) $salah = 'Nomor HP ini sudah terdaftar dengan nama lain. Periksa nomornya atau hubungi panitia.';
        elseif (!$ada && !$terima) $salah = $pagi === 'belum' ? 'Presensi belum dibuka.' : 'Presensi sudah ditutup. Hubungi panitia.';
        else {
            if (!$ada) q('INSERT OR IGNORE INTO peserta (kegiatan_id,nama,instansi,hp,hadir,pagi,siang) VALUES (?,?,?,?,?,?,?)',
                [$k['id'], $nama, $instansi, $hp, $kini = date('Y-m-d H:i:s'), $siang === 'buka' ? 0 : 1, $siang === 'buka' ? $kini : '']);
            $_SESSION['peserta'][$k['id']] = [satu('SELECT id FROM peserta WHERE kegiatan_id = ? AND hp = ?', [$k['id'], $hp])['id'], $hp];
            pesan($ada ? ($siang === 'buka' && $ada['siang'] === '' ? 'Anda sudah terdaftar. Tekan tombol di bawah untuk presensi siang.' : 'Anda sudah terdaftar. Silakan lanjutkan.') : 'Presensi berhasil dicatat.');
            ke($url);
        }
    }
    // Belum waktunya: formulir belum ditampilkan, dan halaman terbuka sendiri pada jamnya.
    if (!$terima && $pagi === 'belum') halaman('Presensi', '<section class="kartu">' . $kepala . tahapan('presensi') . '<p class="pesan info">Presensi dibuka ' . (tgl_tes($k, 'presensi') === date('Y-m-d') ? '' : tanggal(tgl_tes($k, 'presensi')) . ' ') . 'pukul ' . jam($k['presensi_mulai']) . '.</p><p class="redup tengah">Halaman ini terbuka sendiri saat waktunya tiba.</p></section><script>
setInterval(async () => {
  if (document.hidden) return;
  try { const r = await fetch(location.href, {cache: "no-store"}); if (r.ok && new DOMParser().parseFromString(await r.text(), "text/html").querySelector("[name=nama]")) location.replace(' . json_encode($url) . '); } catch {}
}, 15000);</script>');
    halaman('Presensi', '<section class="kartu">' . $kepala . tahapan('presensi') . ($terima ? '' : '<p class="pesan info">Presensi sudah ditutup. Jika sudah pernah mengisi, masukkan nama dan nomor HP yang sama untuk melanjutkan.</p>')
        . ($salah ? '<p class="pesan salah" role="alert">' . h($salah) . '</p>' : '') . '<form method="post">' . csrf()
        . '<label>Nama lengkap<input name="nama" required maxlength="150" autocomplete="name" placeholder="Contoh: Rina Wati" value="' . h(post('nama')) . '">' . ($k['sertifikat'] ? '<small>Nama ini dicetak di sertifikat. Gelar boleh ditulis.</small>' : '') . '</label>'
        . '<label>Asal sekolah<input name="instansi" required maxlength="150" placeholder="Contoh: SMA Negeri 1" value="' . h(post('instansi')) . '"></label>'
        . '<label>Nomor HP<input name="hp" type="tel" inputmode="tel" required maxlength="20" autocomplete="tel" placeholder="Contoh: 081234567890" value="' . h(post('hp')) . '"><small>Pakai nomor yang sama saat pretest dan posttest, supaya nilai Anda tersambung.</small></label>'
        . '<button>Catat kehadiran</button></form></section>');
}

if ($kirim && post('aksi') === 'siang') {
    if ($siang !== 'buka') pesan('Presensi siang sedang tidak dibuka. Hubungi panitia.', 'salah');
    else { q("UPDATE peserta SET siang = ? WHERE id = ? AND siang = ''", [date('Y-m-d H:i:s'), $saya['id']]); pesan('Presensi siang berhasil dicatat.'); }
    ke($url);
}

$layak = $k['sertifikat'] && satu("SELECT 1 FROM pengerjaan WHERE peserta_id = ? AND tes = 'posttest'", [$saya['id']]);
if (($_GET['unduh'] ?? '') === 'sertifikat') {
    if (!$layak) { pesan('Sertifikat tersedia setelah posttest dikirim.', 'salah'); ke($url); }
    require __DIR__ . '/sertifikat.php';
    sertifikat_peserta($k, $saya, true);
}
// Nama simpanan jawaban sementara di HP peserta (lihat tes.js).
$draf = fn(string $t) => 'draf-' . $k['kode'] . '-' . $saya['id'] . '-' . strtotime($saya['hadir']) . '-' . $t;
$tes = $_GET['tes'] ?? '';
if (is_string($tes) && isset(TES[$tes])) {
    if (satu('SELECT id FROM pengerjaan WHERE peserta_id = ? AND tes = ?', [$saya['id'], $tes])) { pesan(TES[$tes] . ' sudah Anda kerjakan.'); ke($url); }
    // Yang sudah membuka soal tetap boleh mengirim, supaya jawabannya tidak hilang saat tes ditutup.
    $mulai = &$_SESSION['mulai'][$k['id']][$tes];
    if (keadaan_tes($k, $tes) === 'buka') $mulai = true;
    elseif (!$kirim || !$mulai) { pesan(TES[$tes] . ' belum bisa dibuka. Tunggu arahan panitia.', 'salah'); ke($url); }
    $soal = ambil_soal($k['id'], $tes);
    if (!$soal) { pesan('Soal belum tersedia.', 'salah'); ke($url); }
    $isian = is_array($_POST['j'] ?? null) ? $_POST['j'] : [];
    $salah = '';
    if ($kirim) {
        $dapat = $total = $no = 0; $simpan = [];
        foreach ($soal as $s) {
            if ($s['jenis'] === 'teks') continue;
            $no++;
            $v = baca_jawaban($s, $isian[$s['id']] ?? null);
            if ($v === false) { $salah = "Jawaban nomor $no belum benar."; break; }
            if ($v === null && $s['wajib']) { $salah = "Pertanyaan nomor $no belum dijawab."; break; }
            if (dinilai($s)) { $total += $s['poin']; if (jawaban_benar($s, $v)) $dapat += $s['poin']; }
            if ($v !== null) $simpan[$s['id']] = $v;
        }
        if (!$salah) {
            db()->beginTransaction();
            $baru = q('INSERT OR IGNORE INTO pengerjaan (peserta_id,tes,nilai,selesai) VALUES (?,?,?,?)',
                [$saya['id'], $tes, $total > 0 ? 100 * $dapat / $total : null, date('Y-m-d H:i:s')])->rowCount();
            if ($baru) {
                $id = db()->lastInsertId();
                foreach ($simpan as $sid => $v) q('INSERT INTO jawaban VALUES (?,?,?)', [$id, $sid, $v]);
            }
            db()->commit();
            pesan('Jawaban ' . TES[$tes] . ' terkirim. Terima kasih.');
            ke($url);
        }
    }
    halaman(TES[$tes], '<section class="kartu"><h1>' . TES[$tes] . '</h1><p class="redup">' . h($k['nama']) . '</p>' . tahapan($tes) . '<p>Tanda <span class="wajib">*</span> berarti wajib diisi. Jawaban hanya bisa dikirim satu kali.</p></section>'
        . ($salah ? '<p class="pesan salah" role="alert">' . $salah . '</p>' : '') . '<form method="post" data-draf="' . h($draf($tes)) . '"' . ($kirim ? ' data-terisi' : '') . '>' . csrf() . tampil_soal($soal, $isian, $saya['id'] . $tes) . '<button>Kirim jawaban</button></form><dialog class="tanya"><h2>Kirim jawaban sekarang?</h2><p>Jawaban tidak bisa diubah lagi setelah dikirim.</p><div class="baris"><button type="button" class="kedua" value="batal">Periksa lagi</button><button type="button" value="ya">Ya, kirim</button></div></dialog><div class="kemajuan" role="status"><span></span><i><u></u></i></div><script src="tes.js?v=2"></script>');
}

$selesai = array_column(semua('SELECT tes FROM pengerjaan WHERE peserta_id = ?', [$saya['id']]), 'tes');
$isi = '<section class="tanda-hadir"><div class="acara"><h1>' . h($k['nama']) . '</h1><p>' . ikon('kegiatan') . tanggal($k['tanggal']) . '</p><p>' . ikon('lokasi') . h($k['lokasi']) . '</p></div>'
    . '<div class="orang"><i aria-hidden="true">' . h(inisial($saya['nama'])) . '</i><div><small>Selamat datang</small><b>' . h($saya['nama']) . '</b><span>' . h($saya['instansi']) . '</span></div></div>'
    . '<div class="lencana">' . ikon('centang') . '<span><b>' . ($saya['pagi'] ? 'Kehadiran tercatat' : 'Kehadiran siang tercatat') . '</b>' . tanggal($saya['hadir']) . ', pukul ' . date('H.i', strtotime($saya['hadir'])) . '</span></div></section>'
    . (count($selesai) === count(TES) ? '<section class="kartu tuntas"><h2>Terima kasih, semua tahap sudah selesai</h2><p>Jawaban Anda sudah tersimpan. ' . ($k['sertifikat'] ? 'Sertifikat bisa diunduh di bagian bawah.' : 'Halaman ini boleh ditutup.') . '</p></section>' : '') . '<div class="pilihan">';
$menunggu = $saya['siang'] === '' && $siang === 'belum';
if ($saya['siang'] !== '') { if ($saya['pagi']) $isi .= '<div class="pilih-tes siang selesai">' . ikon('centang') . '<span><b>Presensi siang</b><small>Tercatat pukul ' . date('H.i', strtotime($saya['siang'])) . '</small></span></div>'; }
elseif ($siang === 'buka') $isi .= '<form method="post" class="pilih-tes siang">' . ikon('peserta') . '<span><b>Presensi siang</b><small>Diisi setelah ishoma</small></span>' . csrf() . '<input type="hidden" name="aksi" value="siang"><button>Catat kehadiran siang</button></form>';
elseif ($siang === 'belum') $isi .= '<div class="pilih-tes siang kunci-tes">' . ikon('gembok') . '<span><b>Presensi siang</b><small>Dibuka ' . (tgl_tes($k, 'siang') === date('Y-m-d') ? '' : tanggal(tgl_tes($k, 'siang')) . ' ') . 'pukul ' . jam($k['siang_mulai']) . '</small></span></div>';
foreach (TES as $t => $label) {
    $ket = $t === 'pretest' ? 'Dikerjakan sebelum materi' : 'Dikerjakan setelah materi';
    $st = in_array($t, $selesai, true) ? 'selesai' : keadaan_tes($k, $t);
    $menunggu = $menunggu || in_array($st, ['belum', 'tutup'], true);
    $jumlah = satu("SELECT COUNT(*) n FROM pertanyaan WHERE kegiatan_id = ? AND jenis <> 'teks' AND untuk IN ('keduanya', ?)", [$k['id'], $t])['n'];
    if ($st !== 'selesai' && $jumlah) $ket .= ' · ' . $jumlah . ' pertanyaan';
    $info = match ($st) {
        'selesai' => 'Sudah dikerjakan', 'buka' => 'Kerjakan sekarang', 'lewat' => 'Waktu sudah habis', 'tutup' => 'Belum dibuka panitia',
        'belum' => 'Dibuka ' . (tgl_tes($k, $t) === date('Y-m-d') ? '' : tanggal(tgl_tes($k, $t)) . ' ') . 'pukul ' . jam($k[$t . '_mulai']),
    };
    if ($st === 'buka' && $k[$t] == 2 && $k[$t . '_sampai'] !== '') $ket .= ', sampai pukul ' . jam($k[$t . '_sampai']);
    $dalam = ikon(match ($st) { 'selesai' => 'posttest', 'buka' => 'pretest', default => 'gembok' }) . '<span><b>' . $label . '</b><small>' . $ket . '</small></span><em>' . $info . '</em>';
    $isi .= $st === 'buka' ? '<a class="pilih-tes ' . $t . '" href="' . $url . '&amp;tes=' . $t . '">' . $dalam . '</a>' : '<div class="pilih-tes ' . ($st === 'selesai' ? 'selesai' : 'kunci-tes') . '">' . $dalam . '</div>';
}
$isi .= '</div>';
if ($k['sertifikat']) $isi .= '<section class="kartu kartu-sertifikat' . ($layak ? '' : ' belum') . '">' . ikon($layak ? 'sertifikat' : 'gembok') . '<div><h2>Sertifikat</h2><p>' . ($layak ? 'Atas nama <b>' . h($saya['nama']) . '</b><br>Jika namanya salah, hubungi panitia sebelum mengunduh.' : 'Bisa diunduh setelah posttest dikirim.') . '</p></div>'
    . ($layak ? '<a class="tombol" href="' . $url . '&amp;unduh=sertifikat">Unduh sertifikat (PDF)</a>' : '') . '</section>';
$isi .= ($menunggu ? '<p class="redup tengah">Halaman ini memperbarui sendiri saat tahap berikutnya dibuka.</p><script>
// Dicek di belakang layar, supaya internet yang putus sebentar tidak mengganti halaman ini dengan halaman error.
setInterval(async () => {
  if (document.hidden) return;
  try {
    const r = await fetch(location.href, {cache: "no-store"});
    if (!r.ok) return;
    const baru = new DOMParser().parseFromString(await r.text(), "text/html").querySelector(".pilihan");
    if (baru?.innerHTML !== document.querySelector(".pilihan").innerHTML) location.replace(' . json_encode($url) . ');
  } catch {}
}, 15000);</script>' : '')
    . ($selesai ? '<script>try{' . implode('', array_map(fn($t) => 'localStorage.removeItem(' . json_encode($draf($t)) . ');', $selesai)) . '}catch{}</script>' : '')
    . '<form method="post">' . csrf() . '<input type="hidden" name="aksi" value="ganti"><button class="tautan">Bukan Anda? Ganti peserta</button></form>';
halaman($k['nama'], $isi);

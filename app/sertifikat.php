<?php
// Pembuat sertifikat PDF (A4 mendatar) dengan FPDF.
require_once __DIR__ . '/fpdf/fpdf.php';

/** Isian sertifikat beserta nilai bawaannya. */
const SRT = ['penyelenggara' => '', 'nomor' => '', 'tanggal' => '', 'keterangan' => '', 'tempat' => '', 'jabatan' => '', 'penandatangan' => '', 'nip' => ''];
function isian_sertifikat(array $k): array { return array_merge(SRT, array_intersect_key(json_decode($k['srt'], true) ?: [], SRT)); }

class SertifikatPdf extends FPDF {
    /** Huruf bawaan PDF memakai Windows-1252; huruf di luar itu diganti yang terdekat. */
    static function t(string $s): string { return (string)@iconv('UTF-8', 'windows-1252//TRANSLIT//IGNORE', $s); }
    function bidang(array $titik, array $rgb): void {
        $this->SetFillColor(...$rgb);
        $s = '';
        foreach ($titik as $i => [$x, $y]) $s .= sprintf('%.2F %.2F %s ', $x * $this->k, ($this->h - $y) * $this->k, $i ? 'l' : 'm');
        $this->_out($s . 'h f');
    }
    /** Satu baris di tengah; huruf mengecil sendiri kalau terlalu panjang. */
    function tengah(float $y, string $s, string $font, string $gaya, float $ukuran, array $rgb, float $lebar = 230, float $x = 148.5): void {
        $s = self::t($s);
        do { $this->SetFont($font, $gaya, $ukuran); } while ($this->GetStringWidth($s) > $lebar && ($ukuran -= 0.5) > 7);
        $this->SetTextColor(...$rgb);
        $this->Text($x - $this->GetStringWidth($s) / 2, $y, $s);
    }
}

/** Mengirim PDF ke browser. $unduh: true untuk diunduh, false untuk dilihat. */
function kirim_sertifikat(array $k, string $nama, string $asal, ?int $no, bool $unduh): never {
    $d = isian_sertifikat($k);
    [$tua, $ungu, $koral, $kuning, $abu] = [[51, 38, 90], [93, 78, 144], [240, 149, 140], [253, 192, 4], [90, 84, 110]];
    $p = new SertifikatPdf('L', 'mm', 'A4');
    $p->SetAutoPageBreak(false);
    $p->SetTitle('Sertifikat ' . $nama, true); // true: teks sudah UTF-8
    $p->AddPage();
    // Sudut kiri atas dan kanan bawah
    $p->bidang([[0, 0], [92, 0], [0, 70]], $kuning);
    $p->bidang([[0, 0], [82, 0], [0, 62]], $koral);
    $p->bidang([[0, 0], [72, 0], [0, 54]], $ungu);
    $p->bidang([[0, 0], [40, 0], [0, 30]], $tua);
    $p->bidang([[297, 210], [205, 210], [297, 140]], $kuning);
    $p->bidang([[297, 210], [215, 210], [297, 148]], $koral);
    $p->bidang([[297, 210], [225, 210], [297, 156]], $ungu);
    $p->bidang([[297, 210], [257, 210], [297, 180]], $tua);
    $p->SetDrawColor(...$ungu); $p->SetLineWidth(0.5); $p->Rect(10, 10, 277, 190);

    $p->tengah(40, 'SERTIFIKAT', 'Times', 'B', 42, $tua);
    if ($d['nomor'] !== '' && $no !== null) $p->tengah(49, 'Nomor: ' . str_replace('{no}', sprintf('%03d', $no), $d['nomor']), 'Helvetica', '', 11, $abu);
    $p->tengah(63, 'Diberikan kepada', 'Helvetica', '', 13, $abu);
    $p->tengah(80, $nama, 'Times', 'BI', 34, $ungu, 215);
    $p->SetDrawColor(...$kuning); $p->SetLineWidth(0.9); $p->Line(78.5, 85, 218.5, 85);
    $p->tengah(93, $asal, 'Helvetica', '', 13, $abu);
    $p->tengah(105, 'atas partisipasinya sebagai peserta dalam kegiatan', 'Helvetica', '', 13, $abu);
    // Judul panjang mengecil supaya tetap muat tiga baris dan tidak menimpa tulisan di bawahnya.
    $judul = SertifikatPdf::t($k['nama']); $u = 18.5;
    do { $p->SetFont('Helvetica', 'B', $u -= 0.5); } while ($p->GetStringWidth($judul) > 210 * 2.6 && $u > 11);
    $p->SetTextColor(...$tua);
    $p->SetXY(43.5, 109); $p->MultiCell(210, $u * 0.47, $judul, 0, 'C');
    $y = min($p->GetY(), 135) + 6;
    $p->tengah($y, ($d['penyelenggara'] !== '' ? 'diselenggarakan oleh ' . $d['penyelenggara'] : 'yang telah diselenggarakan'), 'Helvetica', '', 12.5, $abu);
    $p->tengah($y + 6.5, 'di ' . $k['lokasi'] . ', ' . ($d['tanggal'] ?: tanggal($k['tanggal'])), 'Helvetica', '', 12.5, $abu);
    if ($d['keterangan'] !== '') $p->tengah($y + 13, $d['keterangan'], 'Helvetica', 'I', 11.5, $abu);
    // Tanda tangan: ruang kosong untuk tanda tangan basah atau stempel
    if ($d['penandatangan'] !== '') {
        if ($d['tempat'] !== '') $p->tengah(160, $d['tempat'], 'Helvetica', '', 11.5, $abu, 100);
        $p->tengah(166, $d['jabatan'], 'Helvetica', '', 11.5, $abu, 100);
        $p->tengah(190, $d['penandatangan'], 'Helvetica', 'B', 12, $tua, 100);
        if ($d['nip'] !== '') $p->tengah(195.5, $d['nip'], 'Helvetica', '', 10.5, $abu, 100);
    }
    $isi = $p->Output('S');
    $file = trim(preg_replace('/[^A-Za-z0-9]+/', '-', (string)@iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $nama)), '-') ?: 'peserta';
    header('Content-Type: application/pdf');
    header('Content-Disposition: ' . ($unduh ? 'attachment' : 'inline') . '; filename="Sertifikat-' . $file . '.pdf"');
    header('Content-Length: ' . strlen($isi));
    header('Cache-Control: private, no-store');
    echo $isi;
    exit;
}

/** Sertifikat milik peserta. Nomor urut diberikan sekali, saat pertama kali dibuat, lalu tidak berubah. */
function sertifikat_peserta(array $k, array $s, bool $unduh): never {
    if ($s['no_sertifikat'] === null) {
        q('UPDATE peserta SET no_sertifikat = (SELECT COALESCE(MAX(no_sertifikat), 0) + 1 FROM peserta WHERE kegiatan_id = ?) WHERE id = ? AND no_sertifikat IS NULL', [$k['id'], $s['id']]);
        $s = satu('SELECT * FROM peserta WHERE id = ?', [$s['id']]);
    }
    kirim_sertifikat($k, $s['nama'], $s['instansi'], (int)$s['no_sertifikat'], $unduh);
}

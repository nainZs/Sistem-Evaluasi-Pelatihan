# Sistem Evaluasi Pelatihan

Sistem berbasis web untuk presensi QR, pretest, dan posttest pada kegiatan pengabdian kepada masyarakat. Peserta cukup memindai QR dari HP, tanpa memasang aplikasi atau membuat akun.

## Fitur

**Peserta**
- Presensi pagi dengan memindai QR, lalu mengisi nama, asal sekolah, dan nomor HP. Bisa dibuka otomatis sesuai jam
- Presensi siang (setelah ishoma) cukup satu tombol, bisa dibuka otomatis sesuai jam
- Halaman pilihan pretest dan posttest, terkunci sampai waktunya
- Sertifikat PDF yang bisa diunduh peserta setelah mengirim posttest
- Penunjuk jumlah soal yang sudah dijawab

**Panitia**
- Editor soal yang tersimpan otomatis: pilihan ganda, kotak centang, dropdown, jawaban singkat, paragraf, skala linear, dan rating
- Poin, soal wajib, dan pengacakan urutan pilihan jawaban
- Buka dan tutup tes secara manual atau sesuai tanggal dan jam
- Nilai, N-Gain, dan rata-rata skala dihitung otomatis
- Unduhan CSV yang bisa dibuka di Excel
- Daftar peserta yang diperbarui otomatis
- Layar QR terpisah untuk proyektor

## Kebutuhan

- PHP 8.3 atau lebih baru
- Ekstensi `pdo_sqlite` dan `mbstring`

Tidak perlu MySQL. Database SQLite dibuat otomatis di folder `data` saat pertama kali dijalankan.

## Menjalankan

Di Windows, klik dua kali `mulai.bat`. Ekstensi PHP yang belum aktif dinyalakan otomatis, tanpa mengubah `php.ini`. Di sistem lain:

```bash
php -S 0.0.0.0:8000 -t public
```

| Halaman | Alamat |
|---|---|
| Panitia | `http://localhost:8000/admin.php` |
| Peserta | Alamat dari QR di menu **QR presensi** |

Jika muncul **PHP belum siap** atau `could not find driver`, sistem dijalankan tanpa `mulai.bat` dan ekstensi `pdo_sqlite` belum aktif. Jalankan lewat `mulai.bat`, atau hapus tanda `;` di depan `extension=pdo_sqlite` dan `extension=mbstring` pada `php.ini`.

HP peserta harus berada di jaringan yang sama dengan laptop. Jika halaman tidak terbuka dari HP, izinkan PHP di Windows Firewall.

### Akses dari internet (sementara)

`mulai-online.bat` membuka sistem lewat [Cloudflare Tunnel](https://github.com/cloudflare/cloudflared), sehingga peserta bisa memakai jaringan apa pun. Unduh `cloudflared-windows-amd64.exe` dari halaman rilis resminya, lalu simpan sebagai `alat/cloudflared.exe`.

Selama tunnel menyala, QR memakai alamat internet secara otomatis. Alamatnya berubah setiap kali dijalankan ulang, dan laptop harus tetap menyala. Matikan mode tidur laptop, karena alamatnya mati saat laptop tidur. Cara ini cocok untuk uji coba, bukan pengganti hosting.

## Alur kegiatan

1. Buat kegiatan, lalu susun soal di menu **Soal**.
2. Buka pretest di **Ringkasan**, lalu tampilkan QR.
3. Peserta presensi dan mengerjakan pretest.
4. Setelah materi, buka posttest atau pakai jadwal.
5. Lihat hasil di **Ringkasan** dan **Peserta dan nilai**, lalu unduh untuk Excel.

Soal terkunci setelah ada jawaban masuk. Gunakan **Salin ke kegiatan baru** untuk mencoba atau memakai ulang soal.

N-Gain = (posttest - pretest) / (100 - pretest). Kategori: tinggi mulai 0,70, sedang 0,30 sampai 0,69, rendah di bawah 0,30.

## Keamanan data

- Folder `data` berisi data pribadi peserta dan kunci jawaban. Folder ini dikecualikan lewat `.gitignore` dan tidak boleh diunggah.
- Saat memasang di hosting, arahkan document root ke folder `public`, supaya `app` dan `data` tidak bisa diakses dari web. Gunakan HTTPS.
- Halaman panitia terbuka tanpa kata sandi hanya di laptop yang menjalankan server bawaan PHP. Dari perangkat lain, kata sandi selalu diminta.
- Di hosting, kata sandi panitia dibuat oleh orang pertama yang membuka `admin.php`. Buka halaman itu segera setelah pemasangan.
- Tautan masuk tanpa kata sandi bersifat opsional. Simpan hash SHA-256 dari kode acak yang panjang di `data/tautan-panitia.txt`, lalu bagikan `admin.php?masuk=KODE`. Tautan ini memberi akses penuh. Hapus berkasnya untuk mencabut akses.

## Struktur

```
app/      Logika aplikasi (lib.php, admin.php, peserta.php)
public/   Berkas yang diakses browser
data/     Database dan sesi, dibuat otomatis
alat/     Tempat cloudflared.exe, tidak ikut diunggah
```

## Pustaka

[qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) oleh Kazuhiko Arase, lisensi MIT.

[FPDF](http://www.fpdf.org) oleh Olivier Plathey, untuk membuat sertifikat PDF. Lisensinya ada di `app/fpdf/license.txt`.

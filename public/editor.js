// Editor soal: setiap perubahan disimpan otomatis sesaat setelah berhenti mengetik.
(() => {
  const akar = document.getElementById('editor');
  let { soal: awal, jenis: JENIS, versi } = JSON.parse(document.getElementById('data-soal').textContent);
  const terkunci = akar.dataset.kunci === '1';
  const IKON = { singkat: '▬', paragraf: '☰', pilihan: '◉', centang: '☑', dropdown: '▼', skala: '⟷', rating: '☆' };
  const KELOMPOK = [['singkat', 'paragraf'], ['pilihan', 'centang', 'dropdown'], ['skala', 'rating']];
  const BERPILIHAN = ['pilihan', 'centang', 'dropdown'];
  const UNTUK = { keduanya: 'Pretest dan posttest', pretest: 'Pretest saja', posttest: 'Posttest saja' };
  let soal = awal, aktif = -1, berubah = false, menyimpan = false, jeda;
  const lanjutan = new WeakSet(); // soal yang "Pengaturan lain"-nya sedang dibuka

  function el(tag, sifat = {}, ...anak) {
    const e = document.createElement(tag);
    for (const [k, v] of Object.entries(sifat)) {
      if (k.startsWith('on')) e[k] = v;
      else if (k === 'class') e.className = v;
      else if (k in e && k !== 'list') e[k] = v;
      else e.setAttribute(k, v);
    }
    e.append(...anak.filter(a => a !== null && a !== undefined));
    return e;
  }
  const baru = () => ({ id: 0, untuk: 'keduanya', jenis: 'pilihan', teks: '', ket: '', wajib: true, acak: false, poin: 1, opsi: ['', ''], benar: [] });

  const status = el('span', { class: 'redup' });
  status.setAttribute('role', 'status');
  const daftar = el('div');
  akar.append(daftar);
  if (!terkunci) akar.append(el('div', { class: 'bilah' },
    el('button', { type: 'button', onclick: () => tambah(baru()) }, '+ Tambah soal'),
    el('button', { type: 'button', class: 'kedua', onclick: () => tambah({ ...baru(), jenis: 'teks', wajib: false, opsi: [] }) }, '+ Judul bagian'),
    status));

  function tandai() {
    berubah = true;
    clearTimeout(jeda);
    jeda = setTimeout(simpan, 800);
  }
  window.addEventListener('beforeunload', e => { if (berubah) e.preventDefault(); });

  function tambah(s) {
    // Pertanyaan baru muncul di bawah yang sedang dibuka, seperti Google Form.
    const i = aktif >= 0 ? aktif + 1 : soal.length;
    if (aktif >= 0 && s.id === 0 && s.teks === '') s.untuk = soal[aktif].untuk;
    soal.splice(i, 0, s);
    buka(i); tandai();
  }
  function buka(i, fokus = '.teks-soal') {
    aktif = i; gambar();
    const k = daftar.children[i];
    if (!k) return;
    k.scrollIntoView({ block: 'nearest' });
    k.querySelector(fokus)?.focus();
  }
  function geser(i, arah) {
    const j = i + arah;
    if (j < 0 || j >= soal.length) return;
    [soal[i], soal[j]] = [soal[j], soal[i]];
    buka(j, arah < 0 ? '.naik' : '.turun'); tandai();
  }

  const ikat = (s, k) => e => { s[k] = e.target.value; tandai(); };
  const pilih = (isi, nilai, ubah, label) => {
    const p = el('select', { 'aria-label': label, onchange: ubah });
    for (const [v, t] of Object.entries(isi)) p.append(el('option', { value: v, selected: String(nilai) === v }, t));
    return p;
  };
  const alat = (teks, label, klik, kelas = '') => el('button', { type: 'button', class: 'alat ' + kelas, title: label, 'aria-label': label, onclick: klik }, teks);

  function gantiJenis(s, j) {
    s.jenis = j;
    if (BERPILIHAN.includes(j)) {
      if (!s.opsi.length) s.opsi = ['', ''];
      if (j !== 'centang') s.benar = s.benar.slice(0, 1);
    }
    if (j === 'rating') { s.min = 1; s.max = 5; s.kiri = s.kanan = ''; }
    if (j === 'skala') { s.min ??= 1; s.max ??= 5; s.kiri ??= 'Sangat tidak setuju'; s.kanan ??= 'Sangat setuju'; }
  }

  function barisOpsi(s, i, o) {
    const benar = s.benar.includes(o);
    const kunci = el('button', {
      type: 'button', class: 'kunci' + (s.jenis === 'centang' ? ' kotak' : ''), title: 'Tandai sebagai jawaban benar', 'aria-label': 'Jawaban benar untuk pilihan ' + (o + 1),
      onclick: () => { s.benar = benar ? s.benar.filter(x => x !== o) : s.jenis === 'centang' ? [...s.benar, o] : [o]; tandai(); buka(i, `[data-o="${o}"] .kunci`); }
    }, benar ? '✓' : '');
    kunci.setAttribute('aria-pressed', benar);
    const sisip = (pos, isi) => { s.opsi.splice(pos, 0, ...isi); s.benar = s.benar.map(x => x >= pos ? x + isi.length : x); tandai(); buka(i, `[data-o="${pos + isi.length - 1}"] input`); };
    const teks = el('input', {
      value: s.opsi[o], placeholder: 'Opsi ' + (o + 1), maxLength: 500, 'aria-label': 'Teks pilihan ' + (o + 1),
      oninput: e => { s.opsi[o] = e.target.value; tandai(); },
      onkeydown: e => { if (e.key === 'Enter') { e.preventDefault(); sisip(o + 1, ['']); } },
      onpaste: e => { // Tempel banyak baris sekaligus menjadi beberapa pilihan
        const b = e.clipboardData.getData('text').split(/\r?\n/).map(x => x.trim()).filter(Boolean);
        if (b.length < 2) return;
        e.preventDefault();
        if (s.opsi[o].trim() === '') { s.opsi[o] = b.shift(); }
        sisip(o + 1, b);
      }
    });
    const r = el('div', { class: 'baris-opsi' + (benar ? ' tepat' : '') }, kunci, teks,
      s.opsi.length > 2 ? alat('✕', 'Hapus pilihan ' + (o + 1), () => { s.opsi.splice(o, 1); s.benar = s.benar.filter(x => x !== o).map(x => x > o ? x - 1 : x); tandai(); buka(i, `[data-o="${Math.max(0, o - 1)}"] input`); }) : null);
    r.dataset.o = o;
    return r;
  }

  function kartuUbah(s, i) {
    const judul = s.jenis === 'teks';
    const menu = el('select', { class: 'jenis', 'aria-label': 'Jenis pertanyaan', onchange: e => { gantiJenis(s, e.target.value); tandai(); buka(i, '.jenis'); } });
    KELOMPOK.forEach((g, n) => {
      if (n) menu.append(el('hr'));
      g.forEach(v => menu.append(el('option', { value: v, selected: v === s.jenis }, IKON[v] + '\u2002' + JENIS[v])));
    });
    const k = el('section', { class: 'kartu soal buka' },
      el('div', { class: 'atas' },
        el('textarea', { class: 'teks-soal', rows: 1, value: s.teks, maxLength: 2000, placeholder: judul ? 'Judul bagian' : 'Pertanyaan', 'aria-label': judul ? 'Judul bagian' : 'Pertanyaan', oninput: ikat(s, 'teks') }),
        judul ? null : menu));
    if (BERPILIHAN.includes(s.jenis)) {
      s.opsi.forEach((_, o) => k.append(barisOpsi(s, i, o)));
      k.append(el('div', { class: 'baris-opsi' }, el('span', { class: 'kunci samar' + (s.jenis === 'centang' ? ' kotak' : '') }),
        el('button', { type: 'button', class: 'tambah', onclick: () => { s.opsi.push(''); tandai(); buka(i, `[data-o="${s.opsi.length - 1}"] input`); } }, 'Tambahkan opsi')),
        el('p', { class: 'redup petunjuk' }, s.benar.length ? 'Tanda ✓ hijau = jawaban benar.' : (s.jenis === 'centang' ? 'Klik kotak' : 'Klik lingkaran') + ' di samping jawaban yang benar.'));
    } else if (s.jenis === 'skala') {
      const angka = (a, b) => Object.fromEntries(Array.from({ length: b - a + 1 }, (_, n) => [a + n, String(a + n)]));
      k.append(el('div', { class: 'baris' },
        el('label', {}, 'Mulai dari', pilih(angka(0, 1), s.min, e => { s.min = +e.target.value; tandai(); }, 'Mulai dari')),
        el('label', {}, 'Sampai', pilih(angka(2, 10), s.max, e => { s.max = +e.target.value; tandai(); }, 'Sampai'))),
        el('div', { class: 'baris' },
          el('label', {}, 'Label angka terkecil', el('input', { value: s.kiri, maxLength: 60, oninput: ikat(s, 'kiri') })),
          el('label', {}, 'Label angka terbesar', el('input', { value: s.kanan, maxLength: 60, oninput: ikat(s, 'kanan') }))));
    } else if (s.jenis === 'rating') k.append(el('p', { class: 'bintang' }, '☆ ☆ ☆ ☆ ☆'));
    else if (!judul) k.append(el('p', { class: 'redup petunjuk' }, 'Peserta menulis jawabannya sendiri.'));

    const atur = el('details', { open: lanjutan.has(s), ontoggle: e => e.target.open ? lanjutan.add(s) : lanjutan.delete(s) }, el('summary', {}, 'Pengaturan lain'),
      el('label', {}, 'Tampil di', pilih(UNTUK, s.untuk, ikat(s, 'untuk'), 'Tampil di')),
      el('label', {}, 'Keterangan tambahan', el('input', { value: s.ket, maxLength: 2000, oninput: ikat(s, 'ket') })),
      BERPILIHAN.includes(s.jenis) && s.benar.length ? el('label', {}, 'Poin', el('input', { type: 'number', min: 0, max: 1000, step: 'any', value: s.poin, oninput: ikat(s, 'poin') })) : null,
      BERPILIHAN.includes(s.jenis) ? el('label', { class: 'saklar' }, el('input', { type: 'checkbox', checked: s.acak, onchange: e => { s.acak = e.target.checked; tandai(); } }), 'Acak urutan pilihan untuk tiap peserta') : null,
      el('div', { class: 'urutan' }, 'Urutan soal',
        el('button', { type: 'button', class: 'kedua naik', disabled: i === 0, onclick: () => geser(i, -1) }, 'Pindah ke atas'),
        el('button', { type: 'button', class: 'kedua turun', disabled: i === soal.length - 1, onclick: () => geser(i, 1) }, 'Pindah ke bawah')));
    k.append(el('div', { class: 'kaki' },
      el('span', { class: 'renggang' }),
      alat('⧉', 'Duplikat', () => tambah({ ...structuredClone(s), id: 0 })),
      alat('🗑', 'Hapus', () => { if (!s.teks.trim() || confirm('Hapus soal ini?')) { soal.splice(i, 1); aktif = -1; gambar(); tandai(); } }),
      judul ? null : el('label', { class: 'saklar' }, 'Wajib diisi', el('input', { type: 'checkbox', checked: s.wajib, onchange: e => { s.wajib = e.target.checked; tandai(); } }))), atur);
    return k;
  }

  function kartuLihat(s, i, no) {
    const k = el('section', { class: 'kartu soal' + (s.jenis === 'teks' ? ' sub' : '') });
    k.append(el('div', { class: 'judul' },
      el('b', {}, (no ? no + '. ' : '') + (s.teks.trim() || '(belum diisi)'), s.wajib && no ? el('span', { class: 'wajib' }, ' *') : null),
      terkunci ? null : el('button', { type: 'button', class: 'tautan', 'aria-label': 'Ubah ' + (no ? 'pertanyaan ' + no : 'judul'), onclick: e => { e.stopPropagation(); buka(i); } }, 'Ubah')));
    if (s.ket) k.append(el('p', { class: 'redup' }, s.ket));
    if (BERPILIHAN.includes(s.jenis)) s.opsi.forEach((t, o) => k.append(el('div', { class: 'lihat-opsi' + (s.benar.includes(o) ? ' tepat' : '') },
      el('i', { class: s.jenis === 'centang' ? 'kotak' : '' }, s.benar.includes(o) ? '✓' : ''), t || '(kosong)')));
    if (s.jenis === 'rating') k.append(el('p', { class: 'bintang' }, '☆ ☆ ☆ ☆ ☆'));
    if (s.jenis === 'skala') k.append(el('p', {}, `${s.min} ${s.kiri ? '(' + s.kiri + ')' : ''} sampai ${s.max} ${s.kanan ? '(' + s.kanan + ')' : ''}`));
    const nilai = BERPILIHAN.includes(s.jenis) ? (s.benar.length && +s.poin > 0 ? +s.poin + ' poin' : 'tidak dinilai') : null;
    k.append(el('p', { class: 'redup kecil' }, [JENIS[s.jenis], UNTUK[s.untuk], nilai, s.acak && 'pilihan diacak'].filter(Boolean).join(' · ')));
    if (!terkunci) { k.classList.add('bisa'); k.onclick = () => buka(i); }
    return k;
  }

  function gambar() {
    let no = 0;
    daftar.replaceChildren(...soal.map((s, i) => { const n = s.jenis === 'teks' ? 0 : ++no; return i === aktif ? kartuUbah(s, i) : kartuLihat(s, i, n); }));
    if (!soal.length) daftar.append(el('section', { class: 'kartu' }, el('p', {}, 'Belum ada soal. Klik "+ Tambah soal" untuk mulai.')));
  }

  // Mengembalikan kekurangan soal, atau '' jika sudah lengkap.
  function kurang(s) {
    if (!s.teks.trim()) return 'pertanyaannya masih kosong';
    if (!BERPILIHAN.includes(s.jenis)) return '';
    const o = s.opsi.map(x => x.trim()).filter(Boolean);
    return o.length < 2 ? 'butuh minimal 2 pilihan' : new Set(o).size < o.length ? 'ada pilihan yang sama' : '';
  }
  const tulis = (t, gagal = false) => { status.textContent = t; status.classList.toggle('gagal', gagal); };

  async function simpan() {
    if (menyimpan) return tandai();
    const i = soal.findIndex(kurang);
    const catatan = i < 0 ? '' : `Soal ${i + 1} dari atas belum lengkap: ${kurang(soal[i])}`;
    // Soal baru yang belum lengkap dilewati. Soal lama yang belum lengkap menahan simpan supaya tidak terhapus.
    if (soal.some(s => s.id && kurang(s))) return tulis(catatan);
    const kirim = soal.filter(s => !kurang(s));
    menyimpan = true; berubah = false; tulis('Menyimpan...');
    let salah = '';
    try {
      const r = await fetch(akar.dataset.simpan, { method: 'POST', body: new URLSearchParams({ csrf: akar.dataset.csrf, versi, soal: JSON.stringify(kirim) }) });
      if (!r.headers.get('content-type')?.includes('json')) throw 0;
      const d = await r.json();
      if (d.salah) salah = d.salah;
      else { versi = d.versi; d.soal.forEach((s, n) => { kirim[n].id = s.id; }); }
    } catch { salah = 'Gagal menyimpan. Sistem mungkin mati. Mencoba lagi...'; jeda = setTimeout(simpan, 5000); }
    menyimpan = false;
    if (salah) { berubah = true; tulis(salah, true); }
    else if (catatan) { berubah = true; tulis(catatan); }
    else if (!berubah) tulis('Tersimpan otomatis ✓');
  }

  gambar(); tulis('Perubahan tersimpan otomatis');
})();

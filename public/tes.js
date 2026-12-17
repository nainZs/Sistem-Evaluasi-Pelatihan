// Penunjuk jumlah soal yang sudah dijawab, simpanan sementara di HP, dan pengingat sebelum mengirim.
(() => {
  const form = document.querySelector('form[data-draf]'), soal = [...form.querySelectorAll('fieldset')], alat = document.querySelector('.kemajuan');
  const tanya = document.querySelector('.tanya'), kunci = form.dataset.draf;
  const kolom = [...form.querySelectorAll('[name^="j["]')];
  const dipilih = x => ['radio', 'checkbox'].includes(x.type);
  let diubah = false;
  const terjawab = f => [...f.querySelectorAll('input,select,textarea')].some(x => dipilih(x) ? x.checked : x.value.trim() !== '');
  function hitung() {
    const n = soal.filter(terjawab).length;
    alat.querySelector('span').textContent = `${n} dari ${soal.length} terjawab`;
    alat.querySelector('u').style.width = 100 * n / soal.length + '%';
  }
  // Jawaban disimpan di HP ini supaya tidak hilang saat halaman termuat ulang. Dihapus setelah berhasil dikirim.
  function simpan() {
    try { localStorage.setItem(kunci, JSON.stringify(kolom.filter(x => dipilih(x) ? x.checked : x.value !== '').map(x => [x.name, x.value]))); } catch {}
  }
  function pulihkan() {
    try {
      const d = JSON.parse(localStorage.getItem(kunci)) || [];
      for (const [nama, nilai] of d) for (const x of kolom) if (x.name === nama) dipilih(x) ? x.value === nilai && (x.checked = true) : (x.value = nilai);
    } catch {}
  }
  if (!('terisi' in form.dataset)) pulihkan();
  form.addEventListener('input', () => { diubah = true; hitung(); simpan(); });
  function kirim() { diubah = false; simpan(); form.submit(); }
  form.addEventListener('submit', e => {
    e.preventDefault();
    // Kotak tanya milik halaman sendiri: confirm() diblokir di sebagian aplikasi pemindai QR.
    if (tanya.showModal) tanya.showModal(); else kirim();
  });
  tanya.addEventListener('click', e => {
    if (e.target.value === 'batal') tanya.close();
    if (e.target.value === 'ya') { e.target.disabled = true; e.target.textContent = 'Mengirim...'; kirim(); }
  });
  // Kembali ke halaman ini setelah gagal mengirim: tombolnya harus bisa dipakai lagi.
  addEventListener('pageshow', () => { const y = tanya.querySelector('[value=ya]'); y.disabled = false; y.textContent = 'Ya, kirim'; if (tanya.open) tanya.close(); });
  addEventListener('beforeunload', e => { if (diubah) e.preventDefault(); });
  hitung();
})();

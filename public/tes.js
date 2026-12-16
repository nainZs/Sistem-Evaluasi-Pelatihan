// Penunjuk jumlah soal yang sudah dijawab, dan pengingat sebelum meninggalkan halaman.
(() => {
  const form = document.querySelector('form'), soal = [...form.querySelectorAll('fieldset')], alat = document.querySelector('.kemajuan');
  let diubah = false;
  const terjawab = f => [...f.querySelectorAll('input,select,textarea')].some(x => ['radio', 'checkbox'].includes(x.type) ? x.checked : x.value.trim() !== '');
  function hitung() {
    const n = soal.filter(terjawab).length;
    alat.querySelector('span').textContent = `${n} dari ${soal.length} terjawab`;
    alat.querySelector('u').style.width = 100 * n / soal.length + '%';
  }
  form.addEventListener('input', () => { diubah = true; hitung(); });
  form.addEventListener('submit', e => {
    if (!confirm('Kirim jawaban sekarang? Jawaban tidak bisa diubah lagi.')) { e.preventDefault(); return; }
    diubah = false;
  });
  addEventListener('beforeunload', e => { if (diubah) e.preventDefault(); });
  hitung();
})();

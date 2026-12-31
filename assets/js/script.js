document.addEventListener('DOMContentLoaded', () => {
  // Tahap 1: validasi ringan untuk memperlihatkan respons antarmuka.
  document.querySelectorAll('[data-demo-form]').forEach(form => {
    form.addEventListener('submit', event => {
      event.preventDefault();
      if (!form.reportValidity()) return;
      alert('Tampilan formulir berhasil diuji. Fungsi penyimpanan akan dibuat pada tahap backend.');
    });
  });
});

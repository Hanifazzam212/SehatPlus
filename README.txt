SEHATPLUS - TAHAP 1 (MONGODB)
=============================

Isi:
- Struktur proyek PHP Native.
- Tampilan login dan registrasi pasien.
- Dashboard dan halaman utama pasien.
- Tampilan login dan dashboard admin.
- Halaman placeholder pengelolaan admin.
- CSS responsif mengikuti mockup proposal.
- Konfigurasi koneksi MongoDB menggunakan MongoDB PHP Library.

CARA MENJALANKAN:
1. Ekstrak folder sehatplus ke D:\XAMPP\htdocs\
2. Pastikan MongoDB Server berjalan.
3. Pastikan ekstensi PHP mongodb aktif di PHP XAMPP.
4. Buka terminal pada folder D:\XAMPP\htdocs\sehatplus
5. Jalankan: composer require mongodb/mongodb
6. Jalankan Apache dari XAMPP.
7. Buka browser: http://localhost/sehatplus/

CATATAN:
Tahap ini adalah kerangka UI/UX dan navigasi awal. Formulir masih berupa demo,
belum melakukan autentikasi atau menyimpan data. Jangan gunakan data pasien asli.
Tahap berikutnya: membuat collection, autentikasi PHP, session/role, dan CRUD MongoDB.

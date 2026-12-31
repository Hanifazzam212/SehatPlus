

\# SehatPlus — Klinik Sehat Plus



Aplikasi web pendaftaran dan antrean online klinik yang dikembangkan untuk membantu proses pelayanan administrasi pasien secara digital.



\## Tentang Proyek



SehatPlus merupakan aplikasi berbasis web yang menyediakan layanan pengelolaan data pasien, dokter, pendaftaran pemeriksaan, dan antrean klinik melalui dua jenis pengguna, yaitu pasien dan administrator.



Proyek ini dikembangkan menggunakan PHP Native dan MongoDB sebagai basis data.



\## Fitur Utama



\### Pasien

\- Registrasi akun pasien.

\- Login dan logout pasien.

\- Dashboard pasien.

\- Melihat dan mengelola profil pasien.

\- Pendaftaran pemeriksaan secara online.

\- Melihat riwayat pendaftaran.

\- Melihat informasi antrean.



\### Administrator

\- Login dan logout administrator.

\- Dashboard administrator.

\- Pengelolaan data pasien.

\- Pengelolaan data dokter.

\- Pengelolaan data pendaftaran dan antrean.

\- Pengelolaan laporan.

\- Pengaturan aplikasi.



\## Teknologi yang Digunakan



| Teknologi | Kegunaan |

|---|---|

| PHP Native | Backend aplikasi |

| MongoDB | Database |

| MongoDB PHP Library | Koneksi PHP dengan MongoDB |

| HTML | Struktur halaman |

| CSS | Tampilan antarmuka |

| JavaScript | Interaksi halaman |

| XAMPP | Server lokal |

| Composer | Manajemen dependensi |

| Git \& GitHub | Version control dan penyimpanan kode |



\## Struktur Folder



```text

sehatplus/

├── admin/          # Modul administrator

├── api/            # API aplikasi

├── assets/

│   ├── css/        # Stylesheet

│   └── js/         # JavaScript

├── config/         # Konfigurasi aplikasi dan database

├── database/       # Dokumentasi database

├── includes/       # Komponen halaman bersama

├── pasien/         # Modul pasien

├── .env.example    # Contoh konfigurasi environment

├── .gitignore

├── composer.json

├── composer.lock

├── index.php       # Halaman login

└── register.php    # Registrasi pasien

```



\## Persyaratan Sistem



Sebelum menjalankan aplikasi, pastikan perangkat telah memiliki:



\- PHP 8.2 atau versi yang kompatibel.

\- XAMPP atau Apache dan PHP.

\- MongoDB Server.

\- Composer.

\- MongoDB PHP Extension.

\- MongoDB PHP Library.



\## Instalasi dan Menjalankan Aplikasi



\### 1. Clone Repository



```bash

git clone https://github.com/Hanifazzam212/SehatPlus.git

```



\### 2. Masuk ke Folder Proyek



```bash

cd SehatPlus

```



\### 3. Instal Dependensi



```bash

composer install

```



\### 4. Konfigurasi Environment



Salin `.env.example` menjadi `.env`, kemudian sesuaikan konfigurasi database.



```env

APP\_ENV=local

APP\_DEBUG=false



MONGODB\_URI=mongodb://127.0.0.1:27017

MONGODB\_DATABASE=SehatPlus

```



Pastikan file `.env` tidak diunggah ke repository karena berisi konfigurasi lokal.



\### 5. Jalankan MongoDB



Pastikan layanan MongoDB Server aktif dan dapat diakses melalui:



```text

mongodb://127.0.0.1:27017

```



\### 6. Jalankan Aplikasi



Tempatkan folder proyek di dalam direktori `htdocs` XAMPP, aktifkan Apache dan MongoDB, kemudian buka:



```text

http://localhost/sehatplus/

```



\## Database



Nama database yang digunakan:



```text

SehatPlus

```



Koneksi database dilakukan melalui konfigurasi pada folder `config/`.



Dokumentasi tambahan mengenai database tersedia pada folder `database/`.



\## Keamanan



Beberapa hal yang diterapkan dalam pengelolaan proyek:



\- Konfigurasi lokal disimpan dalam file `.env`.

\- File `.env` dikecualikan dari Git melalui `.gitignore`.

\- Dependensi dikelola menggunakan Composer.

\- Autentikasi pengguna menggunakan session.

\- Hak akses halaman administrator dan pasien dipisahkan.



\## Pengembang



\*\*Hanif Muhammad Azzam\*\*



Program Studi Teknik Informatika  

Fakultas Sains dan Teknologi  

Universitas Darussalam Gontor



\## Repository



\[GitHub — Hanifazzam212/SehatPlus](https://github.com/Hanifazzam212/SehatPlus)




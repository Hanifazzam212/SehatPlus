DATABASE SEHATPLUS - MONGODB

Nama database:
sehatplus

Rencana collection:
- users
- patients
- doctors
- services
- schedules
- registrations
- queues
- clinic_info

Tidak diperlukan file SQL untuk MongoDB. Database dan collection dapat dibuat
otomatis saat dokumen pertama dimasukkan, atau dibuat melalui MongoDB Compass.

Koneksi PHP:
config/database.php

URI default lokal:
mongodb://127.0.0.1:27017

Sebelum aplikasi dijalankan, aktifkan ekstensi PHP mongodb dan jalankan:
composer require mongodb/mongodb
di folder utama proyek.

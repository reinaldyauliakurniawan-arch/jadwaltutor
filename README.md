# Just Speak Tutor Hub

Web app internal untuk availability tutor, preferensi, jadwal kelas berulang, booking ruangan, audit log, dan dashboard occupancy. PHP 8.3/8.4 native + MySQL/MariaDB, tanpa Composer/Node/build step. Spesifikasi: `PRD — Just Speak Tutor Hub.md`; keputusan tambahan: `DECISIONS.md`.

## Struktur

```
htdocs/          ← SEMUA isi folder ini yang di-upload
  index.php      front controller + router
  install.php    sekali pakai, hapus setelah instalasi
  config.sample.php
  assets/        app.css, app.js, brand/
  app/           (Require all denied) lib/, pages/, views/, sql/, logs/
tests/           runner test (tidak di-upload)
docs/MIGRATION.md
design-system/just-speak-tutor-hub/MASTER.md
```

## Development lokal (Laragon)

1. Buat database `jstutor_dev`, salin `htdocs/config.sample.php` → `htdocs/config.php`, isi `DB_HOST=127.0.0.1`, user `root`, `APP_DEBUG=true`.
2. `php -S 127.0.0.1:8765 -t htdocs htdocs/index.php`, buka `http://127.0.0.1:8765/install.php`, buat admin.
3. Opsional data contoh: `mysql -uroot jstutor_dev < htdocs/app/sql/demo.sql` (password semua tutor demo ada di komentar file itu). Jangan dijalankan di produksi.

## Migrasi dari Excel

```
php tools/import_excel.php "source/SISTEM JADWAL TERPADU.xlsx"
```
MENGOSONGKAN database di `htdocs/config.php` lalu mengisinya dari Excel (ruangan, tutor + akun, availability, siswa, kelas, jadwal). Password awal ada di konstanta atas skrip. Laporan bentrok & data yang perlu dilengkapi: `docs/LAPORAN_MIGRASI.md`.

Untuk hosting: jalankan impor di Laragon, cek hasilnya, lalu **Master data → Unduh backup SQL** dan impor file itu ke database InfinityFree lewat phpMyAdmin (ganti langkah `install.php`).

## Test

```
php tests/run.php            # semua
php tests/run.php class      # satu file (tests/class_test.php)
```
Butuh MySQL/MariaDB lokal; DB `jstutor_test` dibuat ulang setiap run. Kredensial lewat env `TEST_DB_HOST`, `TEST_DB_USER`, `TEST_DB_PASS`, `TEST_DB_NAME`. Keluar dengan kode 1 jika ada yang gagal.

## Deploy ke InfinityFree

1. Buat akun hosting dan database MySQL di panel InfinityFree; catat host MySQL (bukan `localhost`), nama database, username, password.
2. Di laptop: salin `htdocs/config.sample.php` menjadi `htdocs/config.php`, isi kredensial, `APP_DEBUG = false`. (CSS sudah jadi di `assets/app.css`, tidak perlu build.)
3. Upload isi `htdocs/` ke folder `htdocs` akun lewat FTP (FileZilla) atau File Manager. Jangan upload `tests/`, `docs/`, `design-system/`.
4. Aktifkan SSL gratis di panel, tunggu sertifikat aktif. `.htaccess` memaksa HTTPS.
5. Buka `https://<domain>/install.php`: membuat tabel + data awal, lalu form admin pertama.
6. **Hapus `install.php` dari server.** Tes login.
7. (Sekali) cek versi PHP: upload file `info.php` berisi `<?php phpinfo();`, buka, lalu hapus.

### Update berikutnya
Upload hanya file yang berubah. Perubahan skema ditulis sebagai `htdocs/app/sql/migrations/NNN_nama.sql`, lalu admin membuka **Master data → Migrasi & backup → Jalankan migrasi** (file yang belum tercatat di tabel `migrations` dijalankan berurutan). Unduh backup dulu sebelum migrasi.

### Backup & restore
**Master data → Migrasi & backup → Unduh backup SQL** (dianjurkan tiap minggu). Restore: buka phpMyAdmin dari panel InfinityFree → pilih database → tab **Import** → pilih file `.sql` backup → **Go**. File berisi `DROP TABLE` + data lengkap, jadi database kembali persis ke kondisi saat backup. File > 10 MB: pecah dulu atau impor per tabel.

### Integritas audit log
Admin: **Audit log → Verifikasi integritas** menghitung ulang rantai hash dan melaporkan id baris pertama yang diubah di luar aplikasi.

## Keamanan singkat
PDO prepared statement untuk semua query · output lewat `e()` · CSRF di setiap POST · sesi HttpOnly/Secure/SameSite=Lax, logout otomatis 8 jam · login dibatasi 5 gagal/15 menit per username+IP · otorisasi dicek di server per aksi · CSP hanya `'self'` + Google Fonts · `app/` dan `config.php` tidak bisa diakses langsung.

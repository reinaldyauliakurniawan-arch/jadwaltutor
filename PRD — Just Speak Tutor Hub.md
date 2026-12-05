# PRD — Just Speak Tutor Hub

Nov 2, 2026 · @Just Speak

## 1. Konteks, tujuan, dan instruksi kerja

Bangun web app internal **Just Speak Tutor Hub** untuk mengelola availability tutor, preferensi tutor, jadwal kelas berulang, booking ruangan, audit log, dan dashboard occupancy. App ini sementara (interim) sampai Just Speak pindah ke ERP (`github.com/reinaldyauliakurniawan-arch/erpjsv2`, Laravel 13), jadi struktur data wajib meniru ERP (lihat bagian 13).

**Masalah yang diselesaikan**

- Admin tidak punya satu tempat untuk melihat siapa tersedia kapan, siapa mengajar apa, dan ruangan mana yang kosong.
- Perubahan availability dan preferensi diatur ketat oleh perusahaan, jadi setiap perubahan harus tercatat: siapa, apa, kapan, nilai lama, nilai baru.
- Penjadwalan kelas memakan waktu dan rawan bentrok (tutor, ruangan, preferensi).
- Manajemen tidak punya data untuk memutuskan kapan harus merekrut tutor baru.

**Pengguna:** Admin (staf operasional, beberapa orang) dan Tutor (puluhan orang). Siswa tidak login.

### Instruksi wajib untuk Claude Code

1. **Pasang dan pakai skill Ponytail** (`github.com/dietrichgebert/ponytail`, level `full`) selama seluruh pengerjaan. Artinya: perubahan terkecil yang lengkap, tanpa fitur, opsi, abstraksi, atau dependensi yang tidak diminta PRD ini. Validasi di batas kepercayaan, error handling yang mencegah kehilangan data, keamanan, dan aksesibilitas TIDAK boleh dipangkas. Logika berisiko (validasi bentrok, perhitungan occupancy, audit log, versioning availability) wajib punya test.
2. **Pasang dan pakai skill UI/UX Pro Max** (`github.com/nextlevelbuilder/ui-ux-pro-max-skill`) untuk semua pekerjaan tampilan. Jalankan generator design system lalu simpan hasilnya (`--persist --output-dir <root proyek>`) sebelum membuat halaman pertama. Keputusan desain yang sudah ditetapkan di bagian 10 menimpa rekomendasi generator.
3. **Baca repo ERP sebagai referensi**, terutama `app/Http/Controllers/Admin/RoomBookingController.php`, `app/Http/Controllers/Tutor/RoomBookingController.php`, `app/Support/ScheduleFormat.php`, `app/Enums/*`, dan migration `room_bookings`, `classrooms`, `tutor_availability`, `class_sessions`, `schedules`. Tiru aturan bisnisnya, bukan framework-nya.
4. **Kerjakan berurutan sesuai bagian 12 (urutan milestone).** Setiap milestone selesai = test hijau + acceptance criteria terpenuhi.
5. Jika ada hal yang tidak tercakup PRD ini, pilih opsi paling sederhana yang konsisten dengan ERP, lalu catat di `DECISIONS.md` (satu baris per keputusan). Jangan menambah fitur.
6. Bahasa antarmuka: **Bahasa Indonesia**. Nama tabel, kolom, dan kode: bahasa Inggris (sama dengan ERP).

## 2. Batasan InfinityFree dan keputusan stack

Stack final: **PHP 8.3 native (tanpa framework) + MySQL/MariaDB + HTML yang dirender server + JavaScript vanilla seperlunya.** Tidak ada Composer, Node, atau build step di server. Kode harus jalan di PHP 8.3 dan 8.4 (InfinityFree menjalankan 8.x; cek di server dengan `phpinfo()` sekali lalu hapus filenya).

| Batasan InfinityFree | Konsekuensi wajib di kode |
| --- | --- |
| Tidak ada SSH, deploy via FTP / File Manager | Tidak ada Composer di server. Semua kode PHP ditulis sendiri, tanpa folder `vendor/`. |
| Tidak ada cron job, queue worker, WebSocket | Tidak ada pekerjaan terjadwal. Semua perhitungan (jadwal mingguan, occupancy) dilakukan saat request. Tidak ada notifikasi real-time; notifikasi dibaca saat halaman dibuka. |
| Fungsi `mail()` diblokir | Tidak ada fitur email sama sekali. Reset password dilakukan admin. |
| Host MySQL bukan `localhost` | Kredensial DB dibaca dari `config.php` (host, nama DB, user, password dari panel InfinityFree). |
| Batas inode sekitar 30.000 file | Target total file proyek < 200. Tidak ada upload file dari pengguna. |
| Batas hit harian, CPU, I/O, entry process | Satu halaman = 1 request PHP + aset statis minimal. Tailwind TIDAK lewat CDN play-script; pakai satu file CSS hasil build lokal yang di-commit (lihat bagian 10). Ikon pakai SVG inline, bukan icon font eksternal. Hindari query N+1: grid availability dan jadwal dimuat dengan maksimal 5 query per halaman. |
| Batas upload 10 MB per file | Tidak relevan selain saat upload kode. |
| Sistem anti-bot (cookie challenge JavaScript) | App hanya diakses lewat browser. Jangan desain endpoint untuk dipanggil server lain. `fetch()` dari halaman app sendiri aman karena cookie browser ikut terkirim. |
| SSL gratis tersedia, `.htaccess` didukung | Paksa HTTPS dan blokir akses langsung ke folder non-publik lewat `.htaccess`. |

**Alasan tidak memakai Laravel:** tanpa SSH, Laravel butuh upload ribuan file `vendor/` lewat FTP, mendekati batas inode, dan lebih berat per request. App ini cukup kecil untuk PHP native.

**Tailwind:** dipakai sebagai alat build di laptop developer saja (Tailwind CLI standalone binary, bukan npm), output `public/assets/app.css` di-commit. Server hanya menerima CSS jadi.

## 3. Glosarium dan konvensi data

Semua penulisan hari dan slot WAJIB lewat satu helper (`lib/format.php`), meniru `App\Support\ScheduleFormat` di ERP.

| Istilah | Definisi | Bentuk baku di DB |
| --- | --- | --- |
| Hari | Hari dalam seminggu, Senin sebagai hari pertama | `Senin`, `Selasa`, `Rabu`, `Kamis`, `Jumat`, `Sabtu`, `Minggu` |
| Slot (time block) | Rentang jam mengajar | String `HH:MM-HH:MM`, titik dua, tanpa spasi, mis. `09:00-10:30` |
| Slot standar | 6 slot tetap | `09:00-10:30`, `10:30-12:00`, `13:00-14:30`, `14:30-16:00`, `16:00-17:30`, `18:30-20:00` |
| Slot tambahan ("Sesi Tambahan") | Slot di luar 6 slot standar, daftar dikelola admin (CRUD) | Format sama, `is_standard = 0` |
| Availability | Template mingguan per tutor: per hari × slot, berlaku sampai diubah | Tabel `tutor_availability` berversi |
| Kelas | Satu kelompok belajar berulang tiap minggu (siswa, program, jenis, tutor) | `class_sessions` |
| Jadwal kelas | Hari + slot + ruangan mingguan sebuah kelas; satu kelas bisa punya beberapa | `schedules` |
| Pertemuan | Satu kejadian jadwal kelas pada satu tanggal; dihitung saat dibutuhkan, tidak disimpan | Tidak ada tabel |
| Pengecualian pertemuan | Libur atau Postpone untuk satu tanggal | `room_bookings` dengan `type = regular_skip` |
| Booking ruangan | Pemakaian ruangan sekali pada tanggal + slot tertentu | `room_bookings` dengan `type = temporary` |
| Jenis kelas | `private` (P), `semi-private` (SP), `group` (G); nilai tetap seperti ERP, kode tampilan bisa diedit admin | Kolom `class_type` |
| Program | Mata pelajaran, mis. IELTS, TOEFL, General English | `programs.code` + `programs.name` |
| Jenjang | Kategori usia siswa | `SD`, `SMP`, `SMA`, `Kuliah`, `Umum` (enum ERP) |

**Aturan slot tambahan:** slot tambahan tidak boleh tumpang-tindih dengan slot standar maupun slot tambahan lain (validasi saat simpan). Karena tidak ada slot yang tumpang-tindih, semua pengecekan bentrok cukup membandingkan string slot yang sama persis. Jam mulai/selesai slot yang sudah dipakai (ada di availability, jadwal, atau booking) tidak bisa diubah; slot hanya bisa dinonaktifkan (`is_active = 0`), yang menyembunyikannya dari pilihan baru tanpa menghapus data lama.

**Kode sel grid:** `{kode jenis}·{kode program}`, mis. `P·IELTS`, `SP·TOEFL`, `G·GE`. Jika kolom `class_sessions.cell_label` diisi admin, label itu menggantikan kode otomatis.

**Zona waktu:** `Asia/Jakarta` (WIB) di PHP (`date_default_timezone_set`) dan di koneksi MySQL (`SET time_zone = '+07:00'`). Semua timestamp disimpan dalam WIB.

**Minggu:** dimulai Senin (ISO-8601). Tanggal di UI ditulis `Sen, 2 Nov 2026`.

## 4. Peran dan hak akses

Dua peran: `admin` dan `tutor`. Setiap akun tutor terhubung ke tepat satu baris `tutors`. Hak akses dicek di server pada setiap request (bukan hanya menyembunyikan tombol). Akses yang ditolak menghasilkan HTTP 403 dan halaman error berbahasa Indonesia.

| Fitur | Admin | Tutor |
| --- | --- | --- |
| Grid availability semua tutor | Lihat + edit siapa pun | Lihat semua (read-only); edit hanya baris sendiri |
| Preferensi tutor | Lihat + edit siapa pun | Lihat + edit milik sendiri saja |
| Jadwal saya (kartu per hari) | Bisa memilih tutor mana pun | Hanya jadwal sendiri |
| Kelas: buat, ubah, selesaikan | Ya | Tidak |
| Libur / Postpone satu pertemuan | Semua kelas | Hanya kelas yang ia ajar |
| Batalkan Libur / Postpone | Semua | Hanya yang ia buat sendiri |
| Booking ruangan (sekali pakai) | Ya, atas nama siapa pun | Ya, atas nama sendiri |
| Batalkan booking ruangan | Semua | Hanya booking milik sendiri |
| Master data: tutor, siswa, ruangan, program, slot tambahan, kode jenis kelas | CRUD | Tidak (siswa: tidak bisa lihat) |
| Akun pengguna, reset password | Ya | Ganti password sendiri saja |
| Audit log | Semua entri | Hanya entri yang menyangkut dirinya (availability & preferensi sendiri) |
| Dashboard occupancy & ranking | Ya | Tidak (menu tidak tampil, URL langsung → 403) |
| Notifikasi dalam app | Ya | Ya |

**Akun:** admin membuat akun (nama, username, peran, password awal). Kolom `users.must_change_password = 1` memaksa ganti password saat login pertama dan setelah direset admin. Admin pertama dibuat oleh `install.php` (bagian 11). Akun bisa dinonaktifkan (`is_active = 0`), tidak dihapus, supaya audit log tetap utuh.

**Privasi data siswa:** tutor hanya melihat nama siswa di kelas yang ia ajar. Gender dan jenjang siswa hanya terlihat admin, kecuali dalam pesan penolakan yang menyebut aturan preferensi yang dilanggar.

## 5. Skema database

Skema di bawah adalah sumber kebenaran; simpan sebagai `sql/schema.sql` dan jalankan lewat `install.php`. Semua tabel `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci`. Nama tabel dan kolom meniru ERP; kolom yang tidak ada di ERP ditandai `-- [baru]` dan dibahas di bagian 13. Harus jalan di MySQL 8 dan MariaDB 10.6+.

```sql
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  username VARCHAR(50) NOT NULL UNIQUE,            -- [baru] ERP pakai email
  password VARCHAR(255) NOT NULL,                  -- password_hash(PASSWORD_DEFAULT)
  role ENUM('admin','tutor') NOT NULL,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1, -- [baru]
  is_active TINYINT(1) NOT NULL DEFAULT 1,          -- [baru]
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE tutors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  persona VARCHAR(20) NULL,                        -- ERP: S1, S2, dst
  gender ENUM('L','P') NOT NULL,                   -- [baru]
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  preference_notes TEXT NULL,                      -- [baru] catatan bebas, tidak dicek otomatis
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,                      -- ERP: via users.name
  gender ENUM('L','P') NOT NULL,                   -- [baru]
  education_level ENUM('SD','SMP','SMA','Kuliah','Umum') NOT NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE classrooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE,
  capacity INT UNSIGNED NOT NULL,
  kind ENUM('physical','online','offsite') NOT NULL DEFAULT 'physical',
  is_active TINYINT(1) NOT NULL DEFAULT 1,         -- [baru]
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE programs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(10) NOT NULL UNIQUE,                -- [baru] mis. IELTS, TOEFL, GE
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

CREATE TABLE class_types (                          -- [baru] label & kode tampilan yang bisa diedit
  value ENUM('private','semi-private','group') PRIMARY KEY,
  code VARCHAR(5) NOT NULL,                        -- P, SP, G
  label VARCHAR(30) NOT NULL                       -- Private, Semi-private, Group
);

CREATE TABLE time_blocks (                          -- [baru] master slot
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  time_block CHAR(11) NOT NULL UNIQUE,             -- 'HH:MM-HH:MM'
  is_standard TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL,                         -- urut berdasarkan jam mulai
  is_active TINYINT(1) NOT NULL DEFAULT 1
);

CREATE TABLE tutor_availability (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tutor_id INT UNSIGNED NOT NULL,
  day ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu') NOT NULL,
  time_block CHAR(11) NOT NULL,
  status ENUM('available','not_available') NOT NULL,
  valid_from DATETIME NOT NULL,                    -- [baru] versioning
  valid_to DATETIME NULL,                          -- [baru] NULL = versi berlaku sekarang
  is_current TINYINT(1) AS (IF(valid_to IS NULL, 1, NULL)) STORED, -- [baru]
  created_by INT UNSIGNED NOT NULL,                -- [baru] users.id
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_current (tutor_id, day, time_block, is_current),
  KEY idx_range (tutor_id, valid_from, valid_to),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE tutor_program_preferences (            -- [baru] program yang mau diajar
  tutor_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (tutor_id, program_id),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (program_id) REFERENCES programs(id)
);

CREATE TABLE tutor_preference_rules (               -- [baru] aturan penolakan, lihat 6.5
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tutor_id INT UNSIGNED NOT NULL,
  education_levels SET('SD','SMP','SMA','Kuliah','Umum') NULL,
  gender_condition ENUM('any_opposite','all_opposite') NULL,
  min_students TINYINT UNSIGNED NULL,
  max_students TINYINT UNSIGNED NULL,
  class_types SET('private','semi-private','group') NULL,
  reason VARCHAR(255) NOT NULL,                    -- kalimat tutor sendiri
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (tutor_id) REFERENCES tutors(id)
);

CREATE TABLE class_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  program_id INT UNSIGNED NOT NULL,
  class_type ENUM('private','semi-private','group') NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active', -- UI: On going / Selesai
  start_date DATE NOT NULL,                        -- [baru]
  end_date DATE NULL,                              -- [baru] diisi saat kelas diselesaikan
  cell_label VARCHAR(20) NULL,                     -- [baru] override kode sel grid
  notes TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE class_session_student (                -- ERP lewat enrollments; disederhanakan
  class_session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (class_session_id, student_id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (student_id) REFERENCES students(id)
);

CREATE TABLE class_session_tutor (                  -- sama dengan ERP; berisi tutor jadwal yang masih berlaku (disinkronkan setiap jadwal disimpan)
  class_session_id INT UNSIGNED NOT NULL,
  tutor_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (class_session_id, tutor_id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id)
);

CREATE TABLE schedules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_session_id INT UNSIGNED NOT NULL,
  classroom_id INT UNSIGNED NOT NULL,
  day ENUM('Senin','Selasa','Rabu','Kamis','Jumat','Sabtu','Minggu') NOT NULL,
  time_block CHAR(11) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  tutor_id INT UNSIGNED NOT NULL,                  -- [baru] tutor untuk versi jadwal ini
  valid_from DATE NOT NULL,                        -- [baru] versioning, lihat 6.2
  valid_to DATE NULL,                              -- [baru] NULL = masih berlaku
  KEY idx_slot (day, time_block, valid_from, valid_to),
  KEY idx_tutor (tutor_id, day, time_block),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (classroom_id) REFERENCES classrooms(id)
);

CREATE TABLE room_bookings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  classroom_id INT UNSIGNED NOT NULL,
  schedule_id INT UNSIGNED NULL,                   -- diisi untuk regular_skip
  class_session_id INT UNSIGNED NULL,              -- diisi untuk pertemuan pengganti
  replaces_skip_id INT UNSIGNED NULL,              -- [baru] booking pengganti -> skip postpone-nya
  date DATE NOT NULL,
  time_block CHAR(11) NOT NULL,
  type ENUM('regular_skip','temporary') NOT NULL,
  skip_kind ENUM('libur','postpone') NULL,         -- [baru] wajib jika type = regular_skip
  tutor_id INT UNSIGNED NULL,
  created_by INT UNSIGNED NOT NULL,                -- [baru]
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY room_bookings_slot_unique (classroom_id, date, time_block, type),
  KEY idx_date (date, time_block),
  KEY idx_tutor_date (tutor_id, date),
  FOREIGN KEY (classroom_id) REFERENCES classrooms(id),
  FOREIGN KEY (schedule_id) REFERENCES schedules(id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (replaces_skip_id) REFERENCES room_bookings(id),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
);

CREATE TABLE audit_logs (                           -- [baru] append-only, lihat bagian 8
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  user_name VARCHAR(100) NOT NULL,                 -- snapshot
  user_role VARCHAR(10) NOT NULL,                  -- snapshot
  action VARCHAR(30) NOT NULL,
  entity_type VARCHAR(40) NOT NULL,
  entity_id VARCHAR(40) NULL,
  subject_tutor_id INT UNSIGNED NULL,              -- tutor yang terdampak
  summary VARCHAR(255) NOT NULL,
  changes JSON NULL,                               -- {"before":{...},"after":{...}}
  ip VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NOT NULL,
  prev_hash CHAR(64) NOT NULL,
  hash CHAR(64) NOT NULL,
  created_at DATETIME(3) NOT NULL,
  KEY idx_entity (entity_type, entity_id),
  KEY idx_subject (subject_tutor_id, created_at),
  KEY idx_created (created_at)
);

CREATE TABLE notifications (                        -- [baru]
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL,
  title VARCHAR(150) NOT NULL,
  body VARCHAR(500) NOT NULL,
  url VARCHAR(255) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_user_unread (user_id, read_at),
  FOREIGN KEY (user_id) REFERENCES users(id)
);

CREATE TABLE login_attempts (                       -- [baru] rate limit login
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lookup (username, ip, attempted_at)
);

CREATE TABLE migrations (                           -- [baru] migrasi skema via /master
  filename VARCHAR(100) PRIMARY KEY,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);
```

**Data awal (`sql/seed.sql`):** 6 baris `time_blocks` standar (`is_standard = 1`, sort 1–6); 3 baris `class_types` (`private`/P/Private, `semi-private`/SP/Semi-private, `group`/G/Group); ruangan Melbourne, Oxford, Queensland, Sydney, Stanford (kind `physical`, kapasitas 6, admin bisa ubah) dan Other class (kind `offsite`); program IELTS, TOEFL, GE (General English). Tidak ada data tutor/siswa contoh di produksi; data contoh hanya di `sql/demo.sql` untuk development.

**Hapus data:** tidak ada hard delete untuk entitas yang dirujuk riwayat (users, tutors, students, classrooms, programs, class\_sessions, time\_blocks); yang ada hanya nonaktifkan. Hard delete hanya untuk `room_bookings` (pembatalan) dan `tutor_preference_rules`, dan isinya tetap tersimpan di audit log.

## 6. Aturan bisnis

Semua aturan di bagian ini diimplementasikan di `lib/rules.php` sebagai fungsi murni sebisa mungkin (input array, output array error), supaya bisa dites tanpa HTTP. Setiap pelanggaran memblokir penyimpanan; tidak ada mode "warning lalu lanjut". Validasi mengembalikan **semua** pelanggaran sekaligus, bukan hanya yang pertama.

### 6.1 Availability berversi

- Status sel: `available` (Tersedia), `not_available` (Tidak Bersedia), atau tidak ada baris versi berlaku (Belum diisi). Status "terisi kelas" tidak disimpan; dihitung dari jadwal.
- Tutor mengedit baris miliknya di grid, lalu menekan **Simpan** sekali. Server membandingkan dengan versi berlaku dan, untuk setiap sel yang berubah, dalam SATU transaksi: isi `valid_to = NOW()` pada versi lama, lalu sisipkan versi baru dengan `valid_from = NOW()` (kecuali sel dikosongkan, maka hanya menutup versi lama). Baris lama tidak pernah di-UPDATE selain kolom `valid_to`, dan tidak pernah dihapus.
- Satu kali Simpan = satu entri audit log berisi daftar semua sel yang berubah (hari, slot, sebelum, sesudah).
- **Blokir:** sel tidak boleh diubah menjadi `not_available` atau dikosongkan jika tutor punya jadwal kelas aktif di hari + slot itu (jadwal dengan `valid_to` NULL atau ≥ hari ini). Pesan: `Kamu masih mengajar {nama kelas} di {hari} {slot}. Minta admin memindahkan kelas dulu.` Seluruh penyimpanan ditolak, tidak ada yang tersimpan sebagian. Aturan yang sama berlaku saat admin mengedit availability tutor.
- Perubahan berlaku seketika. Availability pada tanggal D slot S = versi dengan `valid_from ≤ D + jam mulai S < COALESCE(valid_to, ∞)`.
- Slot tambahan yang sedang tersedia ditampilkan hijau ("Sesi Tambahan"); slot standar yang tersedia ditampilkan biru.

### 6.2 Kelas berulang dan pertemuan

- Admin membuat kelas: nama, program, jenis, siswa (minimal 1), tanggal mulai, tutor (tepat 1), dan 1 sampai 7 jadwal mingguan (hari + slot + ruangan). Batas jumlah siswa per jenis: `private` = 1, `semi-private` = 2–3, `group` ≥ 2.
- Riwayat jadwal disimpan dengan versi berlaku seperti availability (kolom `schedules.tutor_id`, `valid_from`, `valid_to`, lihat skema). Mengubah hari, slot, ruangan, atau tutor kelas yang sedang berjalan = admin memilih **tanggal berlaku** (default hari ini); sistem menutup baris jadwal lama (`valid_to` = tanggal berlaku − 1 hari) dan membuat baris baru (`valid_from` = tanggal berlaku). Ini menjaga perhitungan occupancy masa lalu tetap benar.
- Pertemuan pada tanggal D ada untuk jadwal J jika: `J.valid_from ≤ D ≤ COALESCE(J.valid_to, ∞)` dan nama hari D = `J.day`. Pertemuan tidak disimpan di tabel; dihitung saat dibutuhkan.
- Status pertemuan yang ditampilkan: **Libur** atau **Postpone** jika ada `regular_skip` untuk (jadwal, tanggal); selain itu **On going**. Status kelas: **On going** (`active`) atau **Selesai** (`inactive`).
- **Selesaikan kelas:** admin memilih tanggal selesai (≥ tanggal mulai, default hari ini). Sistem mengisi `end_date`, `status = inactive`, menutup semua jadwal yang masih berlaku dengan `valid_to = end_date`, dan menghapus skip serta booking pengganti milik kelas itu yang tanggalnya > `end_date` (semuanya tercatat di audit log). Slot tutor otomatis terbuka.
- Kelas yang selesai tidak bisa diaktifkan lagi; buat kelas baru.

### 6.3 Libur dan Postpone (pengecualian satu pertemuan)

- Pelaku: admin (semua kelas) atau tutor yang tercatat di `schedules.tutor_id` jadwal itu.
- Tutor hanya bisa untuk pertemuan yang jam selesainya belum lewat (sama dengan ERP). Admin boleh juga mencatat untuk tanggal lampau, agar data occupancy benar.
- **Libur:** sisipkan `room_bookings` dengan `type = regular_skip`, `skip_kind = libur`, `schedule_id`, `classroom_id` dari jadwal, `tutor_id` jadwal, `notes` = alasan (wajib, maks 255).
- **Postpone:** sama, dengan `skip_kind = postpone`. Opsional langsung isi pengganti (tanggal, slot, ruangan). Pengganti = `room_bookings` `type = temporary`, `class_session_id`, `replaces_skip_id` = id skip, `tutor_id` = tutor jadwal. Pengganti boleh di tanggal + slot yang sama dengan ruangan berbeda (ditampilkan sebagai "Pindah ruangan"). Pengganti harus lolos validasi 6.6 bagian B. Postpone tanpa pengganti tampil di daftar **Postpone belum dijadwalkan ulang** (dasbor admin dan halaman jadwal tutor) dengan tombol **Jadwalkan ulang**.
- Satu kelas hanya punya satu pengganti per skip. Membatalkan skip ikut menghapus penggantinya. Tutor hanya bisa membatalkan skip yang ia buat (`created_by`).

### 6.4 Booking ruangan sekali pakai

Meniru `RoomBookingController` di ERP:

- Booking = `type = temporary` pada (ruangan, tanggal, slot). Tidak boleh untuk slot yang jam selesainya sudah lewat.
- Ditolak jika sudah ada booking `temporary` lain di ruangan + tanggal + slot itu (dijaga juga oleh unique key; tangkap error duplikat dan tampilkan `Slot ini baru saja dibooking orang lain.`).
- Ditolak jika ruangan dipakai pertemuan reguler pada tanggal itu, kecuali pertemuan tersebut sudah di-skip (Libur/Postpone).
- Booking oleh tutor selalu atas nama dirinya; tutor tidak boleh punya pertemuan atau booking lain di tanggal + slot itu. Booking oleh admin boleh dengan atau tanpa tutor; jika dengan tutor, cek yang sama berlaku.
- Booking tanpa `class_session_id` (mis. trial, rapat) dihitung di occupancy ruangan, tidak di occupancy tutor.

### 6.5 Preferensi tutor

Preferensi diisi tutor sendiri (atau admin) dan langsung berlaku. Tiga bagian:

1. **Program yang mau diajar:** checklist dari `programs` aktif. Kosong = boleh semua program (halaman profil menampilkan peringatan "Preferensi program belum diisi").
2. **Aturan penolakan (fleksibel):** tutor membuat 0 sampai 20 aturan. Setiap aturan adalah gabungan kondisi opsional; aturan **cocok** dengan sebuah kelas jika SEMUA kondisi yang diisi terpenuhi. Minimal satu kondisi wajib diisi, dan `reason` wajib (kalimat tutor sendiri, ditampilkan di pesan penolakan).
   - Jenjang: cocok jika ada minimal satu siswa dengan jenjang dalam daftar.
   - Gender: `any_opposite` = ada minimal satu siswa berlawanan gender dengan tutor; `all_opposite` = semua siswa berlawanan gender.
   - Jumlah siswa: cocok jika jumlah siswa kelas di antara `min_students` dan `max_students` (inklusif; boleh isi salah satu).
   - Jenis kelas: cocok jika jenis kelas ada dalam daftar.
   - Contoh: "Tidak mau mengajar lawan jenis kalau siswanya cuma satu" = gender `any_opposite` + `max_students = 1`. "Tidak mau mengajar anak SD" = jenjang `SD`. "Tidak mau kelas grup besar" = jenis `group` + `min_students = 6`.
3. **Catatan bebas** (`tutors.preference_notes`): teks bebas untuk hal yang tidak bisa diatur di atas. TIDAK dicek otomatis; ditampilkan ke admin di samping nama tutor saat memilih tutor kelas.

Kelas **melanggar** preferensi tutor jika programnya tidak ada di daftar program tutor (saat daftar tidak kosong) ATAU ada minimal satu aturan yang cocok.

**Blokir dua arah:** tutor tidak bisa menyimpan preferensi baru yang dilanggar oleh kelas aktif yang sedang ia ajar (pesan menyebut kelasnya, minta admin memindahkan dulu). Admin tidak bisa mengubah gender/jenjang siswa, atau menambah siswa ke kelas, jika hasilnya melanggar preferensi tutor kelas aktif mana pun.

### 6.6 Validasi bentrok

**A. Saat menyimpan jadwal kelas** (buat kelas, tambah/ubah jadwal, ganti tutor, tambah siswa), untuk setiap baris jadwal yang berlaku mulai tanggal T:

1. Slot aktif di `time_blocks` dan tutor berstatus `active`.
2. Availability tutor versi saat ini untuk hari + slot itu = `available`.
3. Tutor tidak punya jadwal lain (kelas mana pun) di hari + slot yang sama yang masa berlakunya tumpang-tindih dengan \[T, ∞).
4. Ruangan tidak dipakai jadwal lain di hari + slot yang sama dengan masa berlaku tumpang-tindih.
5. Tidak ada booking `temporary` di ruangan itu, atau milik tutor itu, pada tanggal ≥ T yang jatuh di hari + slot tersebut.
6. Tidak ada siswa kelas ini yang punya jadwal kelas lain di hari + slot yang sama dengan masa berlaku tumpang-tindih.
7. Untuk ruangan `physical`: kapasitas ≥ jumlah siswa.
8. Preferensi tutor tidak dilanggar (6.5).
9. Dalam satu kelas tidak ada dua jadwal dengan hari + slot sama.

**B. Saat membuat booking atau pertemuan pengganti** pada tanggal D slot S: aturan 6.4, ditambah untuk pertemuan pengganti: availability tutor pada D/S = `available` dan preferensi tidak relevan (kelasnya sudah lolos saat dibuat).

**Konkurensi:** setiap penyimpanan yang divalidasi berjalan dalam transaksi; sebelum validasi, kunci baris `tutors` dan `classrooms` yang terlibat dengan `SELECT … FOR UPDATE`, supaya dua admin tidak bisa memasukkan jadwal bentrok bersamaan.

**Format pesan error:** satu baris per pelanggaran, Bahasa Indonesia, menyebut objeknya. Contoh: `Rabu 14:30-16:00: Ruang Oxford sudah dipakai kelas "IELTS Alisha".` · `Reinaldy tidak bersedia di Jumat 09:00-10:30.` · `Reinaldy menolak kelas ini: "Tidak mengajar lawan jenis jika private".`

### 6.7 Rekomendasi tutor (tombol "Otomatisasi Jadwal")

Di form kelas, setelah admin mengisi program, jenis, siswa, dan satu jadwal (hari + slot, ruangan opsional), panel **Tutor yang cocok** menampilkan semua tutor aktif yang lolos aturan A1–A8 untuk jadwal itu, diurutkan dari occupancy 4 minggu terakhir terendah (bagian 9), sehingga beban kerja merata. Setiap tutor tampil dengan occupancy-nya dan catatan bebas preferensinya. Tutor yang tidak lolos bisa dibuka di bagian "Tidak cocok" beserta alasan pertamanya. Klik tutor = mengisi kolom tutor di form. Logika memakai fungsi validasi yang sama dengan A (tidak ada logika kedua).

### 6.8 Notifikasi dalam app

Tidak ada email. Lonceng di header menampilkan jumlah belum dibaca (dimuat saat halaman dibuka).

| Kejadian | Penerima |
| --- | --- |
| Tutor membuat/membatalkan booking, Libur, atau Postpone | Semua admin aktif |
| Admin membuat/membatalkan booking, Libur, atau Postpone yang menyangkut seorang tutor | Tutor tersebut |
| Admin membuat kelas, mengubah jadwal, atau menyelesaikan kelas | Tutor kelas (lama dan baru jika berganti) |
| Admin mengubah availability atau preferensi seorang tutor | Tutor tersebut |
| Admin mereset password | Tidak ada (diberitahukan langsung) |

## 7. Halaman dan fitur

Routing lewat satu front controller `public/index.php` dengan URL bersih (rewrite `.htaccess`). Semua form memakai POST + token CSRF; aksi baca memakai GET. Setelah login: admin ke `/dashboard`, tutor ke `/jadwal`.

| URL | Peran | Isi |
| --- | --- | --- |
| `/login`, `/logout`, `/password` | Semua | Login, keluar, ganti password |
| `/availability` | Semua | Grid availability (7.1) |
| `/jadwal` | Semua | Jadwal per minggu (7.2) |
| `/ruangan` | Semua | Booking ruangan (7.3) |
| `/preferensi` | Tutor | Preferensi milik sendiri (7.4) |
| `/kelas`, `/kelas/baru`, `/kelas/{id}` | Admin | Daftar, buat, detail/ubah kelas (7.5) |
| `/tutor`, `/tutor/{id}` | Admin | Data tutor + akun, availability, preferensi tutor tersebut |
| `/siswa` | Admin | CRUD siswa |
| `/master` | Admin | Ruangan, program, slot tambahan, kode jenis kelas |
| `/pengguna` | Admin | Akun admin, aktif/nonaktif, reset password |
| `/audit` | Semua | Audit log (bagian 8) |
| `/dashboard` | Admin | Dashboard (bagian 9) |
| `/notifikasi` | Semua | Daftar notifikasi, tandai dibaca |

### 7.1 Grid availability

Mengikuti mockup "Jadwal Ketersediaan Tutor" yang diberikan user.

- Baris = tutor aktif (urut nama), kolom nama tutor sticky di kiri. Header 2 tingkat: hari (Senin–Minggu, warna pembeda per hari dengan kontras teks ≥ 4.5:1), lalu nomor slot. Kolom slot tambahan aktif muncul setelah slot standar di hari masing-masing, header-nya bertanda "+".
- Isi sel, prioritas dari atas: (1) jadwal kelas yang berlaku → kode sel (`P·IELTS` atau `cell_label`) dengan latar netral gelap, tooltip berisi nama kelas, siswa, ruangan; (2) `available` → biru dengan ikon centang (hijau untuk slot tambahan); (3) `not_available` → merah dengan ikon silang; (4) kosong → "Belum diisi". Status tidak boleh dibedakan hanya lewat warna: ikon/teks wajib ada.
- Pencarian nama tutor (filter di sisi klien), filter program dan jenis kelas (sel kelas yang tidak cocok diredupkan).
- Mode edit: tutor menekan **Edit availability saya**; hanya barisnya yang bisa diklik. Klik sel berputar: Belum diisi → Tersedia → Tidak Bersedia → Belum diisi. Sel berisi kelas terkunci. Tombol **Simpan** dan **Batal**; peringatan jika meninggalkan halaman dengan perubahan belum disimpan. Admin memilih tutor dari dropdown untuk masuk mode edit baris tutor itu.
- Admin bisa memilih **Lihat per tanggal** untuk menampilkan grid sebagaimana berlaku pada tanggal tertentu di masa lalu (read-only), memakai kolom versi.
- Di bawah grid: kartu Legenda dan kartu daftar Slot Waktu (seperti mockup), plus ringkasan per tutor di ujung kanan baris: jumlah slot tersedia dan jumlah slot terisi minggu ini.
- Di layar < 768 px: grid tetap bisa digeser horizontal di dalam kontainernya sendiri (halaman tidak ikut bergeser), plus pilihan hari untuk menampilkan satu hari saja.

### 7.2 Jadwal (per minggu)

Mengikuti mockup "Jadwal Tutor": kartu per hari Senin–Minggu, isi kartu = pertemuan pada tanggal itu.

- Navigasi minggu (sebelumnya / minggu ini / berikutnya). Admin punya dropdown tutor; tutor hanya melihat dirinya.
- Setiap pertemuan menampilkan: slot, nama siswa, ruangan, kode kelas, status (On going hijau, Postpone kuning, Libur abu-abu, Pindah ruangan biru, Pengganti ungu), dan keterangan/alasan jika ada. Hari tanpa pertemuan tampil "Tidak ada kelas".
- Booking ruangan sekali pakai milik tutor juga tampil di hari yang sesuai.
- Aksi pada pertemuan yang belum lewat: **Libur**, **Postpone** (modal: alasan wajib, pengganti opsional dengan pilihan tanggal, slot, dan ruangan yang lolos validasi), **Batalkan** (untuk skip yang ia buat). Admin bisa juga untuk pertemuan lampau.
- Panel **Postpone belum dijadwalkan ulang** di atas kartu.

### 7.3 Booking ruangan

Meniru tampilan "room view" di `resources/views/tutor/schedule/index.blade.php` ERP.

- Pilih tanggal (default hari ini, navigasi per hari dan per minggu). Grid baris = ruangan aktif, kolom = slot aktif.
- Isi sel: pertemuan reguler (kode kelas + nama tutor), pertemuan yang di-skip (label Libur/Postpone, sel bisa dibooking), booking sementara (nama pembooking + catatan), atau kosong (tombol **Booking**). Slot yang sudah lewat tampil redup dan tidak bisa diklik.
- Booking milik sendiri bisa dibatalkan dari sel (konfirmasi dulu). Admin bisa membatalkan semua booking.
- Modal booking: catatan opsional (maks 255); admin bisa memilih tutor (opsional).

### 7.4 Preferensi tutor

- Bagian 1: checklist program. Bagian 2: daftar aturan penolakan, masing-masing ditampilkan sebagai kalimat yang dibentuk otomatis dari kondisinya, mis. "Menolak kelas jika: ada siswa lawan jenis, dan jumlah siswa ≤ 1. Alasan: …", dengan tombol ubah/hapus, dan form tambah aturan (kondisi jenjang, gender, jumlah siswa, jenis kelas, alasan). Bagian 3: catatan bebas.
- Setiap simpan divalidasi blokir dua arah (6.5) dan dicatat di audit log.

### 7.5 Kelas (admin)

- Daftar: nama, kode sel, program, jenis, tutor, jadwal ringkas, jumlah siswa, status; filter status/program/tutor; pencarian nama.
- Form buat: nama, program, jenis, tanggal mulai, siswa (pencarian dengan autocomplete dari `students` aktif, dan tombol **Tambah siswa baru** yang membuka form siswa singkat tanpa meninggalkan halaman), jadwal (baris hari + slot + ruangan, bisa tambah/hapus baris), tutor (dengan panel rekomendasi 6.7), label sel opsional, catatan. Error validasi ditampilkan di dekat field yang bersangkutan dan sebagai ringkasan di atas form.
- Detail kelas: data kelas, riwayat versi jadwal, daftar Libur/Postpone/pengganti, tombol **Ubah jadwal** (dengan tanggal berlaku), **Ubah siswa**, **Selesaikan kelas**.

### 7.6 Master data dan akun (admin)

- Ruangan: nama, kapasitas, jenis (physical/online/offsite), aktif. Program: kode (maks 10, huruf kapital), nama, aktif. Slot tambahan: jam mulai, jam selesai, aktif; validasi tidak tumpang-tindih dan format `HH:MM`. Kode jenis kelas: ubah `code` dan `label` untuk 3 jenis tetap.
- Tutor: nama, username, gender, persona (opsional), status. Membuat tutor sekaligus membuat akun `users` dengan password awal acak 10 karakter yang ditampilkan SEKALI ke admin.
- Reset password: menghasilkan password sementara baru (ditampilkan sekali) dan menyalakan `must_change_password`.

## 8. Audit log

Setiap perubahan data dicatat dalam transaksi yang SAMA dengan perubahannya: jika penulisan log gagal, perubahan dibatalkan. Hanya satu fungsi yang menulis log, `audit(string $action, string $entityType, ?string $entityId, string $summary, ?array $before, ?array $after, ?int $subjectTutorId)` di `lib/audit.php`.

**Yang dicatat:** create/update/delete/deactivate pada semua tabel bisnis (availability, preferensi program, aturan preferensi, catatan preferensi, kelas, jadwal, siswa kelas, skip, booking, siswa, tutor, ruangan, program, slot, kode jenis kelas, pengguna), plus `login`, `login_failed`, `logout`, `password_change`, `password_reset`. Password dan hash-nya tidak pernah masuk log.

**Isi `changes`:** hanya kolom yang berubah, dalam bentuk `{"before": {...}, "after": {...}}`. Untuk availability, satu entri per Simpan berisi daftar sel `[{"day":"Rabu","time_block":"14:30-16:00","before":"available","after":"not_available"}]`. `summary` adalah kalimat Indonesia yang bisa dibaca tanpa membuka JSON, mis. `Admin Rina mengubah availability Reinaldy: Rabu 14:30-16:00 Tersedia → Tidak Bersedia`.

**Tidak bisa diubah:** aplikasi tidak punya kode UPDATE atau DELETE untuk `audit_logs`. Karena di InfinityFree siapa pun yang memegang akses phpMyAdmin bisa mengubah tabel, setiap baris membawa rantai hash: `hash = sha256(prev_hash . '|' . created_at . '|' . user_id . '|' . action . '|' . entity_type . '|' . entity_id . '|' . summary . '|' . changes_json)`, dengan `prev_hash` = `hash` baris sebelumnya (baris pertama memakai 64 karakter `0`). Ambil baris sebelumnya dengan `SELECT hash … ORDER BY id DESC LIMIT 1 FOR UPDATE` di dalam transaksi. Halaman audit admin punya tombol **Verifikasi integritas** yang menghitung ulang rantai dan melaporkan id baris pertama yang tidak cocok (atau "Semua 12.345 entri utuh").

**Halaman `/audit`:** tabel terbaru di atas, 50 per halaman, kolom waktu, pelaku (nama + peran), aksi, ringkasan, tombol detail yang membuka sebelum/sesudah berdampingan. Filter: rentang tanggal, pelaku, tutor terdampak, jenis entitas, aksi. Tombol **Unduh CSV** untuk hasil filter (dibuat di PHP dan langsung dikirim sebagai download, tidak disimpan sebagai file). Tutor hanya melihat entri dengan `subject_tutor_id` = dirinya atau `user_id` = dirinya.

**Retensi:** tidak ada penghapusan otomatis.

## 9. Dashboard (khusus admin)

Dashboard menjawab dua pertanyaan: kapan peak dan low season, dan tutor mana yang paling penuh atau paling kosong. Semua angka dihitung saat halaman dibuka di `lib/metrics.php` (fungsi murni, wajib dites), tanpa tabel ringkasan dan tanpa cron.

### 9.1 Filter waktu

Preset: Minggu ini, 4 minggu terakhir (default), Bulan ini, 3 bulan terakhir, 12 bulan terakhir, Rentang khusus (maks 366 hari). Rentang boleh mencakup tanggal mendatang; pertemuan mendatang dihitung sebagai "terjadwal" dan dashboard menampilkan catatan "termasuk jadwal yang belum berlangsung". Pengelompokan grafik: per minggu jika rentang ≤ 92 hari, selain itu per bulan. Filter disimpan di query string supaya bisa dibagikan sebagai tautan.

### 9.2 Definisi

- **Pertemuan terlaksana** pada (tanggal d, slot s): pertemuan reguler (6.2) yang TIDAK punya skip (Libur/Postpone) di tanggal itu, ditambah setiap pertemuan pengganti (`temporary` dengan `class_session_id`). Pertemuan diatribusikan ke `tutor_id` versi jadwal yang berlaku pada d (untuk pengganti: `tutor_id` booking).
- **Slot tersedia tutor t**: pasangan (d, s) dalam rentang di mana versi availability t pada `d + jam mulai s` berstatus `available`.
- **Pemakaian ruangan r**: pasangan (d, s) di mana r dipakai pertemuan terlaksana atau booking `temporary` mana pun.
- Hanya ruangan `physical` yang masuk occupancy ruangan. Ruangan `online` dan `offsite` tidak dihitung.

### 9.3 Rumus

Occupancy tutor t, dengan T = himpunan (d, s) pertemuan terlaksana t dan A = himpunan slot tersedia t (pertemuan di slot yang tidak ditandai tersedia tetap dihitung di penyebut):

```latex
\text{Occ}_{\text{tutor}}(t) = \frac{|T_t|}{|A_t \cup T_t|} \times 100\%
```

Occupancy tutor keseluruhan = Σ|T| ÷ Σ|A ∪ T| untuk semua tutor aktif dalam rentang. Jika penyebut 0, tampilkan "—", bukan 0%.

Occupancy ruangan r, dengan U = himpunan (d, s) pemakaian r, H = jumlah hari dalam rentang, dan S = jumlah slot standar aktif (pemakaian di slot tambahan ikut menambah penyebut agar hasil tidak melebihi 100%):

```latex
\text{Occ}_{\text{ruangan}}(r) = \frac{|U_r|}{H \times S + |U_r^{\text{slot tambahan}}|} \times 100\%
```

### 9.4 Isi halaman

1. **Kartu ringkasan:** occupancy tutor keseluruhan, occupancy ruangan keseluruhan, jumlah pertemuan terlaksana, jumlah tutor aktif, jumlah Postpone belum dijadwalkan ulang (tautan ke daftarnya). Setiap kartu menampilkan perubahan dibanding rentang sebelumnya yang sama panjang (mis. ▲ 4,2 poin).
2. **Grafik tren:** dua garis (occupancy tutor dan occupancy ruangan) per minggu/bulan, sumbu Y 0–100%. Titik tertinggi dan terendah diberi label "Peak" dan "Low". Digambar sebagai SVG inline yang dibuat PHP (tanpa library grafik), dengan tabel data yang bisa dibuka di bawahnya untuk aksesibilitas.
3. **Ranking tutor:** tabel nama, slot tersedia, pertemuan terlaksana, occupancy %, dan bar horizontal kecil. Default urut occupancy tertinggi ("Paling laku"); tombol **Paling kosong** membalik urutan. Tutor dengan penyebut 0 di akhir daftar. Klik nama → `/tutor/{id}`.
4. **Occupancy per ruangan:** tabel nama ruangan, pemakaian, kapasitas slot, occupancy %, diurutkan tertinggi.

Angka ditulis dalam format Indonesia (desimal koma, 1 angka di belakang koma). Performa: maksimal 6 query untuk satu halaman dashboard; perhitungan dilakukan di PHP dengan iterasi tanggal × jadwal.

## 10. UI/UX dan design system

Gaya: **Minimalism dengan sudut membulat dan bayangan halus, kepadatan tinggi ala dashboard, memakai warna brand Just Speak**, sesuai hasil generator UI/UX Pro Max untuk produk ini. Mockup user adalah acuan tata letak, bukan acuan piksel.

**Logo:** user memberikan empat file (folder `brand/`) yang sudah diwarnai ulang ke `#00A982` dengan latar transparan. Salin ke `htdocs/assets/brand/`:

| File | Ukuran | Dipakai di |
| --- | --- | --- |
| `logo-just-speak.png` | 473 × 160 px | Tema terang: halaman login (tinggi tampil 80 px) dan atas sidebar (tinggi tampil 32 px) |
| `logo-just-speak-white.png` | 473 × 160 px | Tema gelap, dan di atas latar warna brand |
| `logomark.png` | 128 × 128 px | Sidebar yang diciutkan dan header mobile (tampil 32 px) |
| `favicon.png` | 64 × 64 px | `<link rel="icon">` |

Logo terang/gelap dipilih dengan `<picture>` + `<source media="(prefers-color-scheme: dark)">`, `alt="Just Speak"`, dengan `width`/`height` eksplisit supaya layout tidak bergeser. Jangan mengubah warna, proporsi, atau menambah efek pada logo.

**Langkah wajib sebelum halaman pertama:**

```bash
python3 <path-skill>/scripts/search.py "internal scheduling dashboard education admin" --design-system --density 8 --variance 3 --motion 3 --persist -p "Just Speak Tutor Hub" --output-dir <root-proyek>
```

Lalu terapkan override berikut ke `design-system/just-speak-tutor-hub/MASTER.md` (override ini menang atas hasil generator):

| Topik | Keputusan | Alasan |
| --- | --- | --- |
| Tema | Terang sebagai default, gelap otomatis lewat `prefers-color-scheme` | Tool kantor dipakai seharian; generator menyarankan gelap |
| Font | **Inter** (400/500/600/700) dari Google Fonts untuk SEMUA teks, fallback `system-ui, sans-serif`; `font-variant-numeric: tabular-nums` di tabel, grid, dan angka dashboard | Font brand; menggantikan Poppins di mockup dan Fira Sans dari generator |
| Warna brand utama | `--brand-500: #00A982` untuk elemen besar dan non-teks: logo, indikator menu aktif, ikon, cincin fokus, garis grafik, angka KPI ≥ 24 px. `--brand-700: #008566` untuk latar tombol utama dan link di atas putih | `#00A982` vs putih hanya 3,0:1, tidak lolos untuk teks kecil; `#008566` vs putih 4,62:1 lolos |
| Warna latar | Putih `#FFFFFF` untuk kartu dan latar utama, abu sangat muda `#F8FAFC` untuk latar halaman di belakang kartu | Brand: hijau + putih |
| Warna sekunder | `--accent: #95D001` (lime) KHUSUS untuk status "Sesi Tambahan", dengan ikon/teks `#1E293B` di atasnya (7,87:1). Dilarang sebagai warna teks di atas putih (1,86:1) dan tidak dipakai untuk hal lain | Satu warna satu makna, supaya legenda grid tidak ambigu |
| Warna status | Tersedia `#2563EB` (biru, teks putih), Tidak Bersedia `#DC2626` (merah, teks putih), Sesi Tambahan `#95D001` (lime, ikon gelap), Terisi kelas `#1E293B` (slate, teks putih), Belum diisi putih bergaris tepi `#CBD5E1`; semua disertai ikon/teks | Sesuai legenda mockup; tidak bergantung pada warna saja; tidak bertabrakan dengan hijau brand |
| Tema gelap | Latar `#0F172A`, kartu `#1B2336`, tombol utama `#00A982` dengan teks `#0F172A` (5,95:1), link `#00A982` | Brand tetap terlihat dan kontras lolos |
| Bentuk | Radius: 6 px sel grid dan badge, 8 px tombol dan input, 12 px kartu, 16 px modal. Bayangan: `shadow-sm` di kartu, `shadow-md` di dropdown, popover, dan modal; tanpa bayangan di sel tabel/grid dan tombol | Permintaan brand: sudut membulat, bayangan seperlunya |
| Animasi | Hanya transisi hover/focus 150–200 ms; tanpa GSAP, tanpa scroll reveal; hormati `prefers-reduced-motion` | Ponytail: tidak menambah dependensi untuk dekorasi |
| Ikon | SVG inline dari set Lucide, disalin hanya yang dipakai ke `views/icons.php` | Tanpa icon font eksternal, hemat request |
| Token | Semua warna, radius, dan bayangan sebagai variabel CSS di `:root` (dan di blok tema gelap), dipetakan ke `theme.extend` di `tailwind.config.js`; tidak ada hex mentah di template | Aturan skill |

**Aturan aksesibilitas (wajib, dicek di checklist skill):** kontras teks ≥ 4.5:1 di kedua tema; fokus keyboard terlihat; semua kontrol bisa dipakai dengan keyboard, termasuk sel grid availability (panah untuk berpindah sel, Spasi untuk memutar status); tombol ikon punya `aria-label`; label form selalu terlihat (bukan placeholder saja); error di dekat field dan diumumkan dengan `aria-live`; target sentuh minimal 44 × 44 px kecuali sel grid desktop (minimal 32 px, dengan mode satu hari di layar kecil yang memakai 44 px).

**Layout:** sidebar kiri (menu sesuai peran) yang berubah menjadi menu atas yang bisa dibuka di < 1024 px; header berisi nama halaman, lonceng notifikasi, dan menu akun. Diuji di lebar 375, 768, 1024, dan 1440 px tanpa scroll horizontal di halaman (hanya di dalam kontainer tabel/grid).

**JavaScript:** vanilla, satu file `public/assets/app.js` < 15 KB, hanya untuk: edit grid availability, modal, autocomplete siswa, filter sisi klien, konfirmasi aksi, dan peringatan perubahan belum disimpan. Halaman tetap bisa dibaca tanpa JavaScript.

**Bahasa dan format:** semua teks UI Bahasa Indonesia; tanggal `Sen, 2 Nov 2026`; angka desimal koma.

## 11. Struktur folder, keamanan, dan deploy

### 11.1 Struktur

Semua yang di-upload berada di dalam `htdocs/` (InfinityFree tidak menyediakan folder di luar webroot). Folder non-publik dilindungi dua lapis: `.htaccess` berisi `Require all denied`, dan setiap file PHP di dalamnya diawali `defined('APP') || exit;`.

```text
repo/
├── htdocs/                 ← isi folder ini yang di-upload via FTP
│   ├── .htaccess           ← rewrite ke index.php, paksa HTTPS, security headers
│   ├── index.php           ← front controller + router (define('APP', true))
│   ├── install.php         ← sekali pakai; menolak jalan jika tabel users sudah berisi
│   ├── config.sample.php   ← disalin jadi config.php (config.php tidak di-commit)
│   ├── assets/             ← app.css (hasil build Tailwind), app.js
│   └── app/                ← .htaccess: Require all denied
│       ├── lib/            ← db, auth, csrf, format, rules, audit, metrics, notify, view
│       ├── pages/          ← satu file per halaman/aksi
│       ├── views/          ← layout.php, icons.php, template halaman
│       ├── sql/            ← schema.sql, seed.sql, demo.sql
│       └── logs/           ← error.log
├── tests/                  ← tidak di-upload
├── tailwind.config.js, src/input.css   ← hanya untuk build lokal
├── DECISIONS.md, README.md
```

### 11.2 Keamanan

- Database: PDO dengan prepared statement untuk SEMUA query, `ATTR_EMULATE_PREPARES = false`, `ERRMODE_EXCEPTION`, charset `utf8mb4`. Tidak ada SQL yang digabung dari input.
- Output: semua data dicetak lewat `e()` (`htmlspecialchars`, ENT\_QUOTES, UTF-8). Data JSON untuk JavaScript lewat `json_encode` dengan flag `JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT`.
- CSRF: token per sesi, wajib di setiap POST, dibandingkan dengan `hash_equals`.
- Sesi: cookie `HttpOnly`, `Secure`, `SameSite=Lax`; `session_regenerate_id(true)` saat login; keluar otomatis setelah 8 jam tanpa aktivitas.
- Password: `password_hash`/`password_verify`, minimal 8 karakter, `password_needs_rehash` saat login.
- Login: setelah 5 gagal dalam 15 menit untuk kombinasi username + IP, tolak percobaan berikutnya selama 15 menit. Pesan gagal tidak membedakan username salah atau password salah.
- Otorisasi dicek di server per aksi, termasuk kepemilikan (tutor hanya mengubah miliknya).
- Header via `.htaccess`: `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy: strict-origin-when-cross-origin`, dan `Content-Security-Policy` yang hanya mengizinkan `'self'` plus `fonts.googleapis.com` (style) dan `fonts.gstatic.com` (font).
- Error: `display_errors = 0` di produksi; detail error dicatat ke `app/logs/error.log`; pengguna melihat halaman error umum berbahasa Indonesia.
- Semua input divalidasi di server: tipe, panjang, enum, keberadaan id, format slot `^\d{2}:\d{2}-\d{2}:\d{2}$`, tanggal valid.

### 11.3 Deploy ke InfinityFree (tulis juga di README.md)

1. Buat akun hosting dan database MySQL di panel InfinityFree; catat host MySQL (bukan `localhost`), nama database, username, dan password.
2. Di laptop: build CSS dengan Tailwind CLI standalone, salin `config.sample.php` menjadi `config.php`, isi kredensial dan `APP_URL`.
3. Upload isi `htdocs/` ke folder `htdocs` akun lewat FTP (FileZilla) atau File Manager.
4. Aktifkan SSL gratis di panel, tunggu sertifikat aktif.
5. Buka `https://<domain>/install.php`: menjalankan `schema.sql` dan `seed.sql`, lalu form pembuatan admin pertama.
6. Hapus `install.php` dari server. Tes login.
7. Update berikutnya: upload hanya file yang berubah. Perubahan skema ditulis sebagai file `app/sql/migrations/NNN_nama.sql` dan dijalankan admin lewat halaman `/master` → **Jalankan migrasi** (tercatat di tabel `migrations` dengan nama file dan waktu; file yang belum tercatat dijalankan berurutan).

**Backup:** halaman `/master` punya tombol **Unduh backup SQL** (dump semua tabel sebagai file `.sql` yang langsung diunduh, dibuat di PHP, tidak disimpan di server). Admin dianjurkan mengunduh tiap minggu; README menjelaskan cara restore lewat phpMyAdmin.

## 12. Urutan pengerjaan, testing, dan acceptance criteria

**Testing tanpa Composer:** satu runner `tests/run.php` (PHP CLI) yang memuat setiap `tests/*_test.php`, memakai `assert`-style helper sendiri (`check($cond, $msg)`), dan database MySQL/MariaDB lokal khusus test yang dibuat ulang dari `schema.sql` setiap run. Perintah: `php tests/run.php`. Keluar dengan kode 1 jika ada yang gagal.

**Test wajib (minimal):** setiap aturan 6.6 A1–A9 punya satu kasus lolos dan satu kasus ditolak; blokir availability (6.1); blokir dua arah preferensi (6.5) termasuk keempat jenis kondisi dan kombinasi "lawan jenis + 1 siswa"; versioning availability dan jadwal (versi lama tertutup, versi baru terbuka, tidak ada dua versi berlaku); Libur/Postpone/pengganti dan pembatalan berantai; aturan booking 6.4 termasuk slot lewat dan race (unique key); rumus 9.3 dengan data kecil yang dihitung manual (termasuk penyebut 0 dan pertemuan di slot yang tidak ditandai tersedia); rantai hash audit (utuh, lalu satu baris diubah langsung di DB → terdeteksi); otorisasi (tutor mencoba mengubah milik tutor lain → 403).

### Milestone (kerjakan berurutan)

1. **Fondasi:** struktur folder, `config`, koneksi DB, `install.php`, login/logout/ganti password, rate limit, CSRF, layout + menu per peran, `audit()` dengan rantai hash, halaman error.
2. **Master data:** ruangan, program, slot tambahan, kode jenis kelas, tutor + akun, siswa, pengguna, reset password.
3. **Availability:** grid (7.1), mode edit, versioning, blokir, lihat per tanggal.
4. **Preferensi:** halaman (7.4), evaluator aturan, blokir dua arah.
5. **Kelas:** form, validasi 6.6 A, rekomendasi 6.7, detail, ubah jadwal dengan tanggal berlaku, selesaikan kelas.
6. **Jadwal mingguan:** halaman 7.2, Libur, Postpone, pengganti, daftar Postpone belum dijadwalkan ulang.
7. **Booking ruangan:** halaman 7.3 dan aturan 6.4.
8. **Notifikasi** (6.8).
9. **Dashboard** (bagian 9).
10. **Audit log UI** (bagian 8), backup SQL, migrasi, README deploy, checklist pra-rilis UI/UX Pro Max.

### Acceptance criteria

- [ ] Tutor mengubah satu sel availability → grid menampilkan nilai baru, tabel menyimpan versi lama dengan `valid_to` terisi, audit log mencatat pelaku, waktu, sebelum, sesudah.
- [ ] Tutor mencoba menandai Tidak Bersedia di slot yang ada kelasnya → ditolak dengan pesan yang menyebut kelasnya; tidak ada perubahan apa pun tersimpan.
- [ ] Admin membuat kelas yang melanggar satu aturan preferensi tutor → ditolak dengan alasan tutor; panel rekomendasi tidak menampilkan tutor itu di daftar cocok.
- [ ] Admin membuat kelas valid → kelas muncul di grid availability (kode `P·IELTS`), di jadwal tutor setiap minggu sejak tanggal mulai, dan di grid ruangan.
- [ ] Admin mengganti kode program IELTS menjadi IEL → semua sel grid ikut berubah; admin mengisi `cell_label` → label itu yang tampil.
- [ ] Tutor me-Postpone pertemuan dengan pengganti → pertemuan asli berstatus Postpone, pengganti tampil di tanggal baru, admin menerima notifikasi, ruangan asli bisa dibooking orang lain.
- [ ] Dua booking bersamaan untuk ruangan + tanggal + slot yang sama → hanya satu tersimpan, yang lain menerima pesan "baru saja dibooking orang lain".
- [ ] Tutor membuka `/dashboard` lewat URL langsung → 403.
- [ ] Dashboard dengan rentang 12 bulan termuat < 2 detik untuk data 60 tutor, 200 kelas aktif, 6 ruangan.
- [ ] Mengubah satu baris `audit_logs` lewat phpMyAdmin → tombol Verifikasi integritas melaporkan id baris itu.
- [ ] Semua halaman lolos checklist pra-rilis UI/UX Pro Max di 375/768/1024/1440 px, tema terang dan gelap, dan bisa dioperasikan dengan keyboard.
- [ ] Total file di `htdocs/` < 200; tidak ada request ke domain selain domain app dan Google Fonts.
- [ ] `php tests/run.php` hijau.

## 13. Catatan migrasi ke ERP dan di luar lingkup

### 13.1 Pemetaan ke ERP

Data app ini harus bisa dipindahkan ke ERP dengan export SQL + skrip mapping, tanpa mengetik ulang. Karena itu nama tabel, nilai enum, format hari (`Senin`) dan format slot (`09:00-10:30`) disamakan dengan ERP.

| App ini | ERP | Yang perlu ditangani saat migrasi |
| --- | --- | --- |
| `users.username` | `users.email` | ERP butuh email; isi manual saat migrasi |
| `tutors.gender`, `students.gender` | Tidak ada | Tambah kolom di ERP atau simpan di `notes` |
| `students.name` | `users.name` via `students.user_id` | Buat `users` untuk tiap siswa |
| `tutor_availability` berversi | `tutor_availability` tanpa versi | Ambil hanya baris dengan `valid_to IS NULL`; riwayat diarsipkan |
| `schedules` berversi + `tutor_id` | `schedules` tanpa versi | Ambil baris yang masih berlaku; tutor lewat `class_session_tutor` |
| `class_session_student` | `enrollments` + `class_session_id` | Enrollment dibuat saat migrasi (data keuangan tidak ada di app ini) |
| `room_bookings` | `room_bookings` | Kolom `skip_kind`, `replaces_skip_id`, `created_by` tidak ada di ERP; Libur/Postpone dipetakan ke `regular_skip` + `notes` |
| `programs.code` | `programs` (punya price, total\_meetings) | Cocokkan berdasarkan nama |
| Preferensi, audit log, notifikasi | Tidak ada | Fitur baru yang perlu dibangun di ERP, atau diarsipkan |

Claude Code wajib membuat `docs/MIGRATION.md` berisi tabel ini versi final setelah implementasi (jika ada kolom yang berubah).

### 13.2 Di luar lingkup (jangan dibangun)

Pendaftaran/enrollment dan pembayaran (tetap di proses lama sampai pindah ke ERP), login siswa, presensi, payroll, email/WhatsApp/push notification, integrasi kalender, import Excel, aplikasi mobile, multi-cabang, multi-bahasa UI, metrik dashboard selain yang ada di bagian 9.

### 13.3 Pertanyaan terbuka

- Daftar ruangan beserta kapasitas sebenarnya (seed memakai kapasitas 6 sebagai tebakan; admin bisa mengubah).
- Daftar program lengkap dan kodenya (seed hanya IELTS, TOEFL, GE).
- Jam slot tambahan yang pertama (diisi admin setelah deploy).

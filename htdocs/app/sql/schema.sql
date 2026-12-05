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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tutors (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NOT NULL UNIQUE,
  persona VARCHAR(20) NULL,                        -- ERP: S1, S2, dst
  gender ENUM('L','P') NULL,                       -- [baru] NULL = belum diisi (migrasi Excel)
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  pay_type ENUM('per_meeting','salaried','guest') NOT NULL DEFAULT 'per_meeting', -- gaji tetap: fee 0; tamu: tanpa availability, fee manual
  salaried_since DATE NULL,
  salaried_until DATE NULL,
  preference_notes TEXT NULL,                      -- [baru] catatan bebas, tidak dicek otomatis
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE students (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,                      -- ERP: via users.name
  gender ENUM('L','P') NULL,                       -- [baru] NULL = belum diisi
  education_level ENUM('SD','SMP','SMA','Kuliah','Umum') NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE classrooms (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL UNIQUE,
  capacity INT UNSIGNED NOT NULL,
  kind ENUM('physical','online','offsite') NOT NULL DEFAULT 'physical',
  is_active TINYINT(1) NOT NULL DEFAULT 1,         -- [baru]
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE programs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(20) NOT NULL UNIQUE,                -- [baru] mis. IELTS, TOEFL, GE
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_types (                          -- [baru] label & kode tampilan yang bisa diedit
  value ENUM('private','semi-private','group') PRIMARY KEY,
  code VARCHAR(5) NOT NULL,                        -- P, SP, G
  label VARCHAR(30) NOT NULL                       -- Private, Semi-private, Group
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE time_blocks (                          -- [baru] master slot
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  time_block CHAR(11) NOT NULL UNIQUE,             -- 'HH:MM-HH:MM'
  is_standard TINYINT(1) NOT NULL DEFAULT 0,
  sort_order INT NOT NULL,                         -- urut berdasarkan jam mulai
  is_active TINYINT(1) NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE tutor_program_preferences (            -- [baru] program yang mau diajar
  tutor_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (tutor_id, program_id),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (program_id) REFERENCES programs(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_sessions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL UNIQUE,
  program_id INT UNSIGNED NOT NULL,
  class_type ENUM('private','semi-private','group') NOT NULL,
  status ENUM('active','inactive') NOT NULL DEFAULT 'active', -- UI: On going / Selesai
  start_date DATE NOT NULL,                        -- [baru]
  end_date DATE NULL,                              -- [baru] diisi saat kelas diselesaikan
  meetings_before SMALLINT UNSIGNED NOT NULL DEFAULT 0, -- pertemuan yang terjadi sebelum absensi di aplikasi
  cell_label VARCHAR(20) NULL,                     -- [baru] override kode sel grid
  notes TEXT NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_session_student (                -- ERP lewat enrollments; disederhanakan
  class_session_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (class_session_id, student_id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE class_session_tutor (                  -- sama dengan ERP; berisi tutor jadwal yang masih berlaku (disinkronkan setiap jadwal disimpan)
  class_session_id INT UNSIGNED NOT NULL,
  tutor_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (class_session_id, tutor_id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
  needs VARCHAR(255) NULL,                         -- [baru] kebutuhan kelas: proyektor, sound, dst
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE meeting_confirmations (               -- [baru] Attend per pertemuan; tanpa baris = Skip
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  schedule_id INT UNSIGNED NOT NULL,
  date DATE NOT NULL,
  needs VARCHAR(255) NULL,
  confirmed_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_meeting (schedule_id, date),
  KEY idx_date (date),
  FOREIGN KEY (schedule_id) REFERENCES schedules(id),
  FOREIGN KEY (confirmed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE login_attempts (                       -- [baru] rate limit login
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(50) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_lookup (username, ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE migrations (                           -- [baru] migrasi skema via /master
  filename VARCHAR(100) PRIMARY KEY,
  applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Absensi (migrasi 003)
CREATE TABLE class_packages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_session_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NOT NULL,
  meetings SMALLINT UNSIGNED NOT NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_class (class_session_id, id),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE attendances (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  class_session_id INT UNSIGNED NOT NULL,
  meeting_no SMALLINT UNSIGNED NOT NULL,
  date DATE NOT NULL,
  period CHAR(7) NOT NULL,
  tutor_id INT UNSIGNED NOT NULL,
  replaced_tutor_id INT UNSIGNED NULL,
  program_id INT UNSIGNED NOT NULL,
  material VARCHAR(255) NULL,
  is_late TINYINT(1) NOT NULL DEFAULT 0,
  is_extra TINYINT(1) NOT NULL DEFAULT 0,
  unpaid_reason VARCHAR(255) NULL,
  unpaid_by INT UNSIGNED NULL,
  fee_override DECIMAL(12,2) NULL,
  fee DECIMAL(12,2) NULL,
  pay_status ENUM('paid','salaried','unpaid','no_rate','external') NULL,      -- external: dibayar di spreadsheet sebelum aplikasi
  signed_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_meeting (class_session_id, meeting_no),
  KEY idx_period (period, tutor_id),
  KEY idx_tutor_date (tutor_id, date),
  FOREIGN KEY (class_session_id) REFERENCES class_sessions(id),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (replaced_tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (signed_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE attendance_students (
  attendance_id INT UNSIGNED NOT NULL,
  student_id INT UNSIGNED NOT NULL,
  status ENUM('present','permitted','absent') NOT NULL,
  gse TINYINT(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (attendance_id, student_id),
  FOREIGN KEY (attendance_id) REFERENCES attendances(id) ON DELETE CASCADE,
  FOREIGN KEY (student_id) REFERENCES students(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE tutor_rates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  tutor_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NOT NULL,
  rate DECIMAL(12,2) NOT NULL,
  valid_from DATE NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rate (tutor_id, program_id, valid_from),
  FOREIGN KEY (tutor_id) REFERENCES tutors(id),
  FOREIGN KEY (program_id) REFERENCES programs(id),
  FOREIGN KEY (created_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE payroll_periods (
  period CHAR(7) PRIMARY KEY,
  locked_at DATETIME NOT NULL,
  locked_by INT UNSIGNED NOT NULL,
  FOREIGN KEY (locked_by) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE import_tabs (                           -- impor absensi spreadsheet (sekali jalan saat go-live)
  tab VARCHAR(100) NOT NULL PRIMARY KEY,
  ord SMALLINT UNSIGNED NOT NULL,
  body MEDIUMTEXT NOT NULL,
  status ENUM('pending','done','failed') NOT NULL DEFAULT 'pending',
  class_session_id INT UNSIGNED NULL,
  report TEXT NULL,
  done_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

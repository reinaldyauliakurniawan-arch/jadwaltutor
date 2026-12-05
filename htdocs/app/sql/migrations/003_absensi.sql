-- Absensi tutor per pertemuan + rekap gaji. Struktur meniru ERP (attendance, attendance_student, tutor_rates) supaya mudah dipindah.
ALTER TABLE programs MODIFY code VARCHAR(20) NOT NULL;
ALTER TABLE class_sessions ADD COLUMN meetings_before SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER end_date;
ALTER TABLE tutors ADD COLUMN pay_type ENUM('per_meeting','salaried') NOT NULL DEFAULT 'per_meeting' AFTER status,
  ADD COLUMN salaried_since DATE NULL AFTER pay_type,
  ADD COLUMN salaried_until DATE NULL AFTER salaried_since;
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
  fee DECIMAL(12,2) NULL,
  pay_status ENUM('paid','salaried','unpaid','no_rate') NULL,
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

-- Konfirmasi Attend per pertemuan + kebutuhan kelas. Tanpa baris = Skip (belum konfirmasi; ruangan boleh dibooking orang lain).
CREATE TABLE meeting_confirmations (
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
ALTER TABLE room_bookings ADD COLUMN needs VARCHAR(255) NULL AFTER notes;

-- Impor absensi spreadsheet: pertemuan sebelum aplikasi dibekukan sebagai "dibayar di spreadsheet" (fee 0) di periode terkunci.
-- import_tabs: rencana impor per tab (dari tools/impor_spreadsheet.php) dan hasilnya; baris '#meta' berisi data umum rencana.
ALTER TABLE attendances MODIFY pay_status ENUM('paid','salaried','unpaid','no_rate','external') NULL;
CREATE TABLE import_tabs (
  tab VARCHAR(100) NOT NULL PRIMARY KEY,
  ord SMALLINT UNSIGNED NOT NULL,
  body MEDIUMTEXT NOT NULL,
  status ENUM('pending','done','failed') NOT NULL DEFAULT 'pending',
  class_session_id INT UNSIGNED NULL,
  report TEXT NULL,
  done_at DATETIME NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

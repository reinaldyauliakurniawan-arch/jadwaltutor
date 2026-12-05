-- Tutor tamu: tanpa availability, fee ad hoc. Fee manual per pertemuan berlaku untuk tutor mana pun.
-- unpaid_by: siapa yang menandai tidak dibayar (tutor sendiri atau admin; tandaan admin tidak bisa dihapus tutor).
ALTER TABLE tutors MODIFY pay_type ENUM('per_meeting','salaried','guest') NOT NULL DEFAULT 'per_meeting';
ALTER TABLE attendances ADD COLUMN fee_override DECIMAL(12,2) NULL AFTER unpaid_reason,
  ADD COLUMN unpaid_by INT UNSIGNED NULL AFTER unpaid_reason;

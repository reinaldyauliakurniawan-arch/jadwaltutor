-- Data contoh HANYA untuk development. Jalankan setelah install.php.
-- Admin dev: username admin, password admin123 (menimpa akun admin id 1).
-- Semua tutor demo memakai password: tutor123

INSERT INTO users (id, name, username, password, role, must_change_password) VALUES
(1, 'Admin', 'admin', '$2y$10$YOeq6q9uMgY.mAnz6fEu2OTwDviwj51aILBJZYrNfUfGCiqqDrQDC', 'admin', 0)
ON DUPLICATE KEY UPDATE name = VALUES(name), username = VALUES(username), password = VALUES(password), must_change_password = 0, is_active = 1;

INSERT INTO users (id, name, username, password, role, must_change_password) VALUES
(2, 'Reinaldy Aulia Kurniawan', 'reinaldy', '$2y$10$pqsZwrIMtdxuBDBin1psiOhLdjQoBbeqX6dGrEhvCALiHxUoD2XMO', 'tutor', 0),
(3, 'Adira Salsabila Kirani', 'adira', '$2y$10$pqsZwrIMtdxuBDBin1psiOhLdjQoBbeqX6dGrEhvCALiHxUoD2XMO', 'tutor', 0),
(4, 'Aina Bima Sena', 'aina', '$2y$10$pqsZwrIMtdxuBDBin1psiOhLdjQoBbeqX6dGrEhvCALiHxUoD2XMO', 'tutor', 0),
(5, 'Audryshafira Aurelia', 'audry', '$2y$10$pqsZwrIMtdxuBDBin1psiOhLdjQoBbeqX6dGrEhvCALiHxUoD2XMO', 'tutor', 0),
(6, 'Berliana Apriani', 'berliana', '$2y$10$pqsZwrIMtdxuBDBin1psiOhLdjQoBbeqX6dGrEhvCALiHxUoD2XMO', 'tutor', 0),
(7, 'Bima Pratama', 'bima', '$2y$10$pqsZwrIMtdxuBDBin1psiOhLdjQoBbeqX6dGrEhvCALiHxUoD2XMO', 'tutor', 0);

INSERT INTO tutors (id, user_id, persona, gender, preference_notes) VALUES
(1, 2, 'S1', 'L', 'Lebih suka kelas sore.'), (2, 3, 'S1', 'P', NULL), (3, 4, 'S2', 'P', NULL),
(4, 5, 'S1', 'P', 'Tidak bisa Minggu.'), (5, 6, 'S2', 'P', NULL), (6, 7, 'S1', 'L', NULL);

-- Availability: pola campuran tersedia / tidak bersedia / kosong.
INSERT INTO tutor_availability (tutor_id, day, time_block, status, valid_from, created_by)
SELECT t.id, d.day, tb.time_block, IF((t.id + d.n + tb.sort_order) % 5 = 0, 'not_available', 'available'), '2026-08-01 00:00:00', 1
FROM tutors t
JOIN (SELECT 'Senin' day, 1 n UNION ALL SELECT 'Selasa', 2 UNION ALL SELECT 'Rabu', 3 UNION ALL SELECT 'Kamis', 4
      UNION ALL SELECT 'Jumat', 5 UNION ALL SELECT 'Sabtu', 6) d
JOIN time_blocks tb
WHERE (t.id * 7 + d.n * 3 + tb.sort_order) % 4 <> 0 OR t.id = 1;

UPDATE tutor_availability SET status = 'available' WHERE tutor_id = 1;

INSERT INTO students (id, name, gender, education_level) VALUES
(1, 'Ikhlas', 'L', 'SMA'), (2, 'Asyifa', 'P', 'Kuliah'), (3, 'Alisha', 'P', 'SMA'), (4, 'Ramzi', 'L', 'Umum'),
(5, 'Ghaib', 'L', 'SMP'), (6, 'Faiz', 'L', 'SMP'), (7, 'Rakha', 'L', 'SMP'), (8, 'Ari Primadassa', 'L', 'Umum'), (9, 'Widya', 'P', 'Kuliah');

INSERT INTO class_sessions (id, name, program_id, class_type, start_date, created_by) VALUES
(1, 'GE Ikhlas', 3, 'private', '2026-09-01', 1), (2, 'IELTS Asyifa', 1, 'private', '2026-09-01', 1),
(3, 'IELTS Alisha', 1, 'private', '2026-09-01', 1), (4, 'TOEFL Ramzi', 2, 'private', '2026-09-01', 1),
(5, 'GE Ghaib Faiz Rakha', 3, 'group', '2026-09-01', 1), (6, 'GE Ari', 3, 'private', '2026-09-01', 1),
(7, 'IELTS Widya', 1, 'private', '2026-09-01', 1);

INSERT INTO class_session_student (class_session_id, student_id) VALUES
(1, 1), (2, 2), (3, 3), (4, 4), (5, 5), (5, 6), (5, 7), (6, 8), (7, 9);

-- Ruangan: 1 Melbourne, 2 Oxford, 3 Queensland, 4 Sydney, 5 Stanford, 6 Other class
INSERT INTO schedules (class_session_id, classroom_id, day, time_block, tutor_id, valid_from) VALUES
(1, 1, 'Senin', '10:30-12:00', 1, '2026-09-01'), (1, 1, 'Rabu', '10:30-12:00', 1, '2026-09-01'), (1, 5, 'Sabtu', '14:30-16:00', 1, '2026-09-01'),
(2, 2, 'Senin', '16:00-17:30', 1, '2026-09-01'), (2, 1, 'Selasa', '16:00-17:30', 1, '2026-09-01'), (2, 1, 'Rabu', '18:30-20:00', 1, '2026-09-01'),
(3, 2, 'Rabu', '14:30-16:00', 1, '2026-09-01'),
(4, 4, 'Jumat', '13:00-14:30', 1, '2026-09-01'),
(5, 3, 'Jumat', '16:00-17:30', 1, '2026-09-01'), (5, 3, 'Sabtu', '16:00-17:30', 1, '2026-09-01'),
(6, 6, 'Jumat', '18:30-20:00', 1, '2026-09-01'),
(7, 1, 'Sabtu', '13:00-14:30', 1, '2026-09-01');

INSERT INTO class_session_tutor (class_session_id, tutor_id) SELECT DISTINCT class_session_id, tutor_id FROM schedules;

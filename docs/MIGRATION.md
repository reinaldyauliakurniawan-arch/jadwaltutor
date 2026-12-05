# Pemetaan ke ERP (erpjsv2)

Nama tabel, nilai enum, format hari (`Senin`) dan slot (`09:00-10:30`) sama dengan ERP. Tidak ada kolom yang berubah dari skema PRD bagian 5.

| App ini | ERP | Yang perlu ditangani saat migrasi |
| --- | --- | --- |
| `users.username` | `users.email` | ERP butuh email; isi manual saat migrasi |
| `users.must_change_password`, `users.is_active` | Tidak ada | Abaikan / akun nonaktif tidak dimigrasi |
| `tutors.gender`, `students.gender`, `students.education_level` (boleh NULL = belum diisi) | Tidak ada / ERP wajib isi | Tambah kolom di ERP atau simpan di `notes`; lengkapi yang masih NULL sebelum migrasi |
| `tutors.preference_notes` | Tidak ada | Arsipkan atau tambah kolom |
| `students.name` | `users.name` via `students.user_id` | Buat `users` untuk tiap siswa |
| `classrooms.is_active` | Tidak ada | Ruangan nonaktif tidak dimigrasi |
| `programs.code` | `programs` (punya price, total_meetings) | Cocokkan berdasarkan nama |
| `class_types` | Enum `ClassType` | Hanya label tampilan; nilai sama |
| `time_blocks` | Enum `TimeBlock` (+ `Custom`) | Slot tambahan dipetakan ke string `HH:MM-HH:MM` yang sama |
| `tutor_availability` berversi | `tutor_availability` tanpa versi | Ambil hanya baris `valid_to IS NULL`; riwayat diarsipkan |
| `schedules` berversi + `tutor_id` | `schedules` tanpa versi | Ambil baris `valid_to IS NULL`; tutor lewat `class_session_tutor` |
| `class_sessions.start_date`, `end_date`, `cell_label` | Tidak ada | Arsipkan atau tambah kolom |
| `class_session_student` | `enrollments` + `class_session_id` | Enrollment dibuat saat migrasi (data keuangan tidak ada di app ini) |
| `room_bookings` | `room_bookings` | `skip_kind`, `replaces_skip_id`, `created_by` tidak ada di ERP; Libur/Postpone dipetakan ke `regular_skip` + `notes` |
| `tutor_program_preferences`, `tutor_preference_rules`, `audit_logs`, `notifications`, `login_attempts`, `migrations` | Tidak ada | Fitur baru di ERP, atau diarsipkan |
| `meeting_confirmations` (Attend + kebutuhan) | Tidak ada (ERP punya attendance terpisah) | Arsipkan, atau petakan ke attendance bila perlu |

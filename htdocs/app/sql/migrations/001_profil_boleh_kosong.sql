-- Data migrasi Excel tidak punya gender tutor/siswa dan jenjang siswa: boleh kosong ("Belum diisi").
ALTER TABLE tutors MODIFY gender ENUM('L','P') NULL;
ALTER TABLE students MODIFY gender ENUM('L','P') NULL, MODIFY education_level ENUM('SD','SMP','SMA','Kuliah','Umum') NULL;

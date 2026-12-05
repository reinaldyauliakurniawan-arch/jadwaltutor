INSERT INTO time_blocks (time_block, is_standard, sort_order, is_active) VALUES
('09:00-10:30', 1, 1, 1), ('10:30-12:00', 1, 2, 1), ('13:00-14:30', 1, 3, 1),
('14:30-16:00', 1, 4, 1), ('16:00-17:30', 1, 5, 1), ('18:30-20:00', 1, 6, 1);

INSERT INTO class_types (value, code, label) VALUES
('private', 'P', 'Private'), ('semi-private', 'SP', 'Semi-private'), ('group', 'G', 'Group');

INSERT INTO classrooms (name, capacity, kind) VALUES
('Melbourne', 6, 'physical'), ('Oxford', 6, 'physical'), ('Queensland', 6, 'physical'),
('Sydney', 6, 'physical'), ('Stanford', 6, 'physical'), ('Other class', 6, 'offsite');

INSERT INTO programs (code, name) VALUES
('IELTS', 'IELTS'), ('TOEFL', 'TOEFL'), ('GE', 'General English');

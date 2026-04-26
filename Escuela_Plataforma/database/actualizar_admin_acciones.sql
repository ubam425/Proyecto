ALTER TABLE teachers
ADD COLUMN status ENUM('active', 'blocked') NOT NULL DEFAULT 'active' AFTER specialty;

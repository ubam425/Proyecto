UPDATE users
SET full_name = 'Administrador Ubam',
    email = 'admin@ubam.test',
    password_hash = '$2y$10$YJoPbwxHKzCcGCIGSRqKvuuqsvxysa.Gu6N.D5C/dmAxXvPrl3P1y',
    role = 'admin',
    theme = 'dark'
WHERE id = 1;

UPDATE users
SET full_name = 'Alumno Demo Ubam',
    email = 'alumno@ubam.test',
    password_hash = '$2y$10$YJoPbwxHKzCcGCIGSRqKvuuqsvxysa.Gu6N.D5C/dmAxXvPrl3P1y',
    role = 'user',
    theme = 'light'
WHERE id = 2;

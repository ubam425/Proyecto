SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS api_tokens;
DROP TABLE IF EXISTS certificates;
DROP TABLE IF EXISTS course_reviews;
DROP TABLE IF EXISTS lesson_progress;
DROP TABLE IF EXISTS course_views;
DROP TABLE IF EXISTS enrollments;
DROP TABLE IF EXISTS lessons;
DROP TABLE IF EXISTS courses;
DROP TABLE IF EXISTS teachers;
DROP TABLE IF EXISTS users;
SET FOREIGN_KEY_CHECKS = 1;

CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin', 'user') NOT NULL DEFAULT 'user',
    avatar_path VARCHAR(255) NULL,
    theme ENUM('light', 'dark') NOT NULL DEFAULT 'light',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE api_tokens (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL UNIQUE,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_api_tokens_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE teachers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(120) NOT NULL,
    email VARCHAR(160) NOT NULL UNIQUE,
    specialty VARCHAR(140) NOT NULL,
    status ENUM('active', 'blocked') NOT NULL DEFAULT 'active',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE courses (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    teacher_id INT UNSIGNED NULL,
    title VARCHAR(180) NOT NULL,
    slug VARCHAR(200) NOT NULL UNIQUE,
    description TEXT NOT NULL,
    category VARCHAR(100) NOT NULL,
    level VARCHAR(40) NOT NULL DEFAULT 'Inicial',
    cover_path VARCHAR(255) NULL,
    status ENUM('draft', 'published') NOT NULL DEFAULT 'published',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_courses_teacher FOREIGN KEY (teacher_id) REFERENCES teachers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lessons (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    title VARCHAR(180) NOT NULL,
    description TEXT NULL,
    video_path VARCHAR(255) NOT NULL,
    sort_order INT UNSIGNED NOT NULL DEFAULT 1,
    duration_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_lesson_order (course_id, sort_order),
    CONSTRAINT fk_lessons_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE enrollments (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    course_id INT UNSIGNED NOT NULL,
    enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_enrollment (user_id, course_id),
    CONSTRAINT fk_enrollments_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_enrollments_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE lesson_progress (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    lesson_id INT UNSIGNED NOT NULL,
    watched_seconds INT UNSIGNED NOT NULL DEFAULT 0,
    completed_at TIMESTAMP NULL DEFAULT NULL,
    views INT UNSIGNED NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_progress (user_id, lesson_id),
    CONSTRAINT fk_progress_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_progress_lesson FOREIGN KEY (lesson_id) REFERENCES lessons(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_views (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NULL,
    viewed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_views_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_views_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE course_reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_review (course_id, user_id),
    CONSTRAINT chk_rating CHECK (rating BETWEEN 1 AND 5),
    CONSTRAINT fk_reviews_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE certificates (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    course_id INT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    certificate_code VARCHAR(32) NOT NULL UNIQUE,
    issued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_certificate (course_id, user_id),
    CONSTRAINT fk_certificates_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
    CONSTRAINT fk_certificates_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO users (id, full_name, email, password_hash, role, avatar_path, theme) VALUES
(1, 'Administrador Ubam', 'admin@ubam.test', '$2y$10$YJoPbwxHKzCcGCIGSRqKvuuqsvxysa.Gu6N.D5C/dmAxXvPrl3P1y', 'admin', NULL, 'dark'),
(2, 'Alumno Demo Ubam', 'alumno@ubam.test', '$2y$10$YJoPbwxHKzCcGCIGSRqKvuuqsvxysa.Gu6N.D5C/dmAxXvPrl3P1y', 'user', NULL, 'light'),
(3, 'Carlos Mendoza', 'carlos@ubam.test', '$2y$10$YJoPbwxHKzCcGCIGSRqKvuuqsvxysa.Gu6N.D5C/dmAxXvPrl3P1y', 'user', NULL, 'dark'),
(4, 'Sofia Ramirez', 'sofia@ubam.test', '$2y$10$YJoPbwxHKzCcGCIGSRqKvuuqsvxysa.Gu6N.D5C/dmAxXvPrl3P1y', 'user', NULL, 'light');

INSERT INTO teachers (id, name, email, specialty, status) VALUES
(1, 'Laura Castillo', 'laura.castillo@edunova.test', 'Desarrollo web frontend', 'active'),
(2, 'Miguel Herrera', 'miguel.herrera@edunova.test', 'Bases de datos y backend', 'active'),
(3, 'Ana Torres', 'ana.torres@edunova.test', 'Diseno UX/UI', 'active');

INSERT INTO courses (id, teacher_id, title, slug, description, category, level, cover_path, status) VALUES
(1, 1, 'HTML, CSS y JavaScript desde cero', 'html-css-js-desde-cero', 'Aprende a crear interfaces modernas, responsivas y con interacciones profesionales para proyectos web reales.', 'Programacion', 'Inicial', NULL, 'published'),
(2, 2, 'PHP y MySQL para aplicaciones web', 'php-mysql-aplicaciones-web', 'Construye aplicaciones dinamicas con autenticacion, formularios, consultas preparadas y paneles administrativos.', 'Backend', 'Intermedio', NULL, 'published'),
(3, 3, 'Diseno de interfaces para plataformas educativas', 'diseno-interfaces-educativas', 'Aprende a organizar informacion, jerarquias visuales, componentes y experiencias utiles para estudiantes.', 'Diseno', 'Inicial', NULL, 'published');

INSERT INTO lessons (id, course_id, title, description, video_path, sort_order, duration_seconds) VALUES
(1, 1, 'Bienvenida y estructura del sitio', 'Conoce el flujo de trabajo y las partes principales de una pagina web.', 'uploads/videos/demo-html-1.mp4', 1, 180),
(2, 1, 'Maquetacion responsive', 'Uso de grid, flex y reglas moviles para adaptar el contenido.', 'uploads/videos/demo-html-2.mp4', 2, 260),
(3, 1, 'Interacciones con JavaScript', 'Eventos, validaciones y cambios dinamicos en pantalla.', 'uploads/videos/demo-html-3.mp4', 3, 320),
(4, 2, 'Conexion segura con PDO', 'Configura PHP para conectarse a MySQL con consultas preparadas.', 'uploads/videos/demo-php-1.mp4', 1, 240),
(5, 2, 'Autenticacion y roles', 'Crea sesiones, protege rutas y separa usuarios de administradores.', 'uploads/videos/demo-php-2.mp4', 2, 300),
(6, 2, 'Reportes administrativos', 'Consulta datos agregados para visualizar actividad y calificaciones.', 'uploads/videos/demo-php-3.mp4', 3, 280),
(7, 3, 'Principios visuales', 'Jerarquia, contraste, espacios y legibilidad en plataformas educativas.', 'uploads/videos/demo-ui-1.mp4', 1, 210),
(8, 3, 'Componentes reutilizables', 'Tarjetas, tablas, barras de progreso y formularios consistentes.', 'uploads/videos/demo-ui-2.mp4', 2, 250);

INSERT INTO enrollments (user_id, course_id, enrolled_at) VALUES
(2, 1, NOW()),
(2, 2, NOW()),
(3, 1, NOW()),
(3, 3, NOW()),
(4, 2, NOW());

INSERT INTO lesson_progress (user_id, lesson_id, watched_seconds, completed_at, views) VALUES
(2, 1, 180, NOW(), 2),
(2, 2, 260, NOW(), 1),
(2, 3, 320, NOW(), 1),
(2, 4, 240, NOW(), 1),
(3, 1, 180, NOW(), 3),
(3, 7, 210, NOW(), 1),
(4, 4, 240, NOW(), 1),
(4, 5, 300, NOW(), 1);

INSERT INTO course_views (course_id, user_id, viewed_at) VALUES
(1, 2, NOW()), (1, 2, NOW()), (1, 3, NOW()), (1, 4, NOW()),
(2, 2, NOW()), (2, 4, NOW()), (2, 4, NOW()),
(3, 3, NOW()), (3, 2, NOW());

INSERT INTO course_reviews (course_id, user_id, rating, comment) VALUES
(1, 2, 5, 'El curso es claro, bien organizado y perfecto para iniciar.'),
(1, 3, 4, 'Me gusto la secuencia de temas y los ejemplos.'),
(2, 4, 5, 'Muy util para entender PHP con base de datos.');

INSERT INTO certificates (course_id, user_id, certificate_code, issued_at) VALUES
(1, 2, 'EDN-HTML-0001', NOW()),
(2, 4, 'EDN-PHPM-0002', NOW());

<?php
declare(strict_types=1);

session_start();
require_once __DIR__ . '/app/helpers.php';

$page = $_GET['page'] ?? 'home';
$currentUser = null;
$dbReady = true;

try {
    $currentUser = current_user();
} catch (Throwable $exception) {
    $dbReady = false;
}

if (!$dbReady) {
    render_install_page($exception ?? null);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    handle_post();
}

render_page($page, $currentUser);

function handle_post(): void
{
    $action = $_POST['action'] ?? '';
    if ($action !== 'login' && $action !== 'register') {
        verify_csrf();
    }

    try {
        match ($action) {
            'login' => action_login(),
            'register' => action_register(),
            'logout' => action_logout(),
            'profile' => action_profile(),
            'teacher' => action_teacher(),
            'teacher_update' => action_teacher_update(),
            'teacher_status' => action_teacher_status(),
            'teacher_delete' => action_teacher_delete(),
            'course' => action_course(),
            'course_update' => action_course_update(),
            'course_status' => action_course_status(),
            'course_delete' => action_course_delete(),
            'lesson' => action_lesson(),
            'enroll' => action_enroll(),
            'complete_lesson' => action_complete_lesson(),
            'review' => action_review(),
            default => redirect_to('home'),
        };
    } catch (Throwable $exception) {
        if ($exception instanceof PDOException) {
            flash('No se pudo conectar a MySQL. Revisa nombre de base, usuario y contrasena en public_html/app/config.php.', 'danger');
        } else {
            flash($exception->getMessage(), 'danger');
        }
        redirect_to($_POST['return_page'] ?? 'home', $_POST['return_params'] ?? []);
    }
}

function action_login(): void
{
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        flash('Correo o contrasena incorrectos.', 'danger');
        redirect_to('login');
    }

    $_SESSION['user_id'] = (int) $user['id'];
    flash('Bienvenido, ' . $user['full_name'] . '.');
    redirect_to($user['role'] === 'admin' ? 'admin' : 'home');
}

function action_register(): void
{
    $name = trim($_POST['full_name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        flash('Completa el registro con correo valido y contrasena de minimo 6 caracteres.', 'danger');
        redirect_to('register');
    }

    $stmt = db()->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, "user")');
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $_SESSION['user_id'] = (int) db()->lastInsertId();
    flash('Tu cuenta fue creada correctamente.');
    redirect_to('home');
}

function action_logout(): void
{
    session_destroy();
    header('Location: index.php');
    exit;
}

function action_profile(): void
{
    $user = require_login();
    $name = trim($_POST['full_name'] ?? '');
    $theme = ($_POST['theme'] ?? 'light') === 'dark' ? 'dark' : 'light';
    $avatar = upload_file('avatar', UPLOAD_AVATAR_DIR, PUBLIC_AVATAR_PATH, ['jpg', 'jpeg', 'png', 'webp']);
    $password = $_POST['password'] ?? '';

    if ($name === '') {
        throw new RuntimeException('El nombre no puede quedar vacio.');
    }

    if ($password !== '') {
        if (strlen($password) < 6) {
            throw new RuntimeException('La nueva contrasena debe tener minimo 6 caracteres.');
        }
        $stmt = db()->prepare('UPDATE users SET full_name = ?, theme = ?, avatar_path = COALESCE(?, avatar_path), password_hash = ? WHERE id = ?');
        $stmt->execute([$name, $theme, $avatar, password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    } else {
        $stmt = db()->prepare('UPDATE users SET full_name = ?, theme = ?, avatar_path = COALESCE(?, avatar_path) WHERE id = ?');
        $stmt->execute([$name, $theme, $avatar, $user['id']]);
    }

    flash('Perfil actualizado.');
    redirect_to('profile');
}

function action_teacher(): void
{
    require_admin();
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $specialty = trim($_POST['specialty'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $specialty === '') {
        throw new RuntimeException('Completa correctamente los datos del profesor.');
    }

    db()->prepare('INSERT INTO teachers (name, email, specialty) VALUES (?, ?, ?)')->execute([$name, $email, $specialty]);
    flash('Profesor registrado.');
    redirect_to('admin_teachers');
}

function action_teacher_update(): void
{
    require_admin();
    $id = (int) ($_POST['teacher_id'] ?? 0);
    $name = trim($_POST['name'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $specialty = trim($_POST['specialty'] ?? '');

    if ($id <= 0 || $name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $specialty === '') {
        throw new RuntimeException('Completa correctamente los datos del profesor.');
    }

    db()->prepare('UPDATE teachers SET name = ?, email = ?, specialty = ? WHERE id = ?')->execute([$name, $email, $specialty, $id]);
    flash('Profesor actualizado.');
    redirect_to('admin_teachers');
}

function action_teacher_status(): void
{
    require_admin();
    $id = (int) ($_POST['teacher_id'] ?? 0);
    $status = ($_POST['status'] ?? 'active') === 'blocked' ? 'blocked' : 'active';
    db()->prepare('UPDATE teachers SET status = ? WHERE id = ?')->execute([$status, $id]);
    flash($status === 'blocked' ? 'Profesor bloqueado.' : 'Profesor activado.');
    redirect_to('admin_teachers');
}

function action_teacher_delete(): void
{
    require_admin();
    $id = (int) ($_POST['teacher_id'] ?? 0);
    db()->prepare('DELETE FROM teachers WHERE id = ?')->execute([$id]);
    flash('Profesor eliminado.');
    redirect_to('admin_teachers');
}

function action_course(): void
{
    require_admin();
    $cover = upload_file('cover', UPLOAD_COVER_DIR, PUBLIC_COVER_PATH, ['jpg', 'jpeg', 'png', 'webp']);
    $stmt = db()->prepare('INSERT INTO courses (teacher_id, title, slug, description, category, level, cover_path, status) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
    $title = trim($_POST['title'] ?? '');
    if ($title === '') {
        throw new RuntimeException('El curso necesita nombre.');
    }
    $slug = strtolower(preg_replace('/[^a-z0-9]+/i', '-', $title)) . '-' . substr(md5((string) microtime()), 0, 5);
    $stmt->execute([
        (int) ($_POST['teacher_id'] ?? 0),
        $title,
        trim($slug, '-'),
        trim($_POST['description'] ?? ''),
        trim($_POST['category'] ?? ''),
        trim($_POST['level'] ?? 'Inicial'),
        $cover,
        $_POST['status'] ?? 'published',
    ]);
    flash('Curso creado.');
    redirect_to('admin_courses');
}

function action_course_update(): void
{
    require_admin();
    $id = (int) ($_POST['course_id'] ?? 0);
    $title = trim($_POST['title'] ?? '');
    if ($id <= 0 || $title === '') {
        throw new RuntimeException('El curso necesita nombre.');
    }

    $cover = upload_file('cover', UPLOAD_COVER_DIR, PUBLIC_COVER_PATH, ['jpg', 'jpeg', 'png', 'webp']);
    $stmt = db()->prepare(
        'UPDATE courses SET teacher_id = ?, title = ?, description = ?, category = ?, level = ?, cover_path = COALESCE(?, cover_path), status = ? WHERE id = ?'
    );
    $stmt->execute([
        (int) ($_POST['teacher_id'] ?? 0),
        $title,
        trim($_POST['description'] ?? ''),
        trim($_POST['category'] ?? ''),
        trim($_POST['level'] ?? 'Inicial'),
        $cover,
        $_POST['status'] ?? 'published',
        $id,
    ]);
    flash('Curso actualizado.');
    redirect_to('admin_courses');
}

function action_course_status(): void
{
    require_admin();
    $id = (int) ($_POST['course_id'] ?? 0);
    $status = ($_POST['status'] ?? 'published') === 'draft' ? 'draft' : 'published';
    db()->prepare('UPDATE courses SET status = ? WHERE id = ?')->execute([$status, $id]);
    flash($status === 'draft' ? 'Curso bloqueado.' : 'Curso activado.');
    redirect_to('admin_courses');
}

function action_course_delete(): void
{
    require_admin();
    $id = (int) ($_POST['course_id'] ?? 0);
    db()->prepare('DELETE FROM courses WHERE id = ?')->execute([$id]);
    flash('Curso eliminado.');
    redirect_to('admin_courses');
}

function action_lesson(): void
{
    require_admin();
    $courseId = (int) ($_POST['course_id'] ?? 0);
    $video = upload_file('video', UPLOAD_VIDEO_DIR, PUBLIC_VIDEO_PATH, ['mp4', 'webm', 'ogg']);
    if (!$video) {
        throw new RuntimeException('Selecciona un video para la leccion.');
    }
    $stmt = db()->prepare('INSERT INTO lessons (course_id, title, description, video_path, sort_order, duration_seconds) VALUES (?, ?, ?, ?, ?, ?)');
    $stmt->execute([
        $courseId,
        trim($_POST['title'] ?? 'Leccion'),
        trim($_POST['description'] ?? ''),
        $video,
        (int) ($_POST['sort_order'] ?? 1),
        (int) ($_POST['duration_seconds'] ?? 0),
    ]);
    flash('Video agregado al curso.');
    redirect_to('admin_lessons', ['course_id' => $courseId]);
}

function action_enroll(): void
{
    $user = require_login();
    $courseId = (int) ($_POST['course_id'] ?? 0);
    db()->prepare('INSERT IGNORE INTO enrollments (user_id, course_id) VALUES (?, ?)')->execute([$user['id'], $courseId]);
    flash('Curso agregado a tu aprendizaje.');
    redirect_to('course', ['id' => $courseId]);
}

function action_complete_lesson(): void
{
    $user = require_login();
    $lessonId = (int) ($_POST['lesson_id'] ?? 0);
    $courseId = (int) ($_POST['course_id'] ?? 0);
    if (!user_can_open_lesson($lessonId, $courseId, (int) $user['id'])) {
        throw new RuntimeException('Completa las lecciones anteriores primero.');
    }

    db()->prepare(
        'INSERT INTO lesson_progress (user_id, lesson_id, watched_seconds, completed_at, views)
         VALUES (?, ?, ?, NOW(), 1)
         ON DUPLICATE KEY UPDATE watched_seconds = GREATEST(watched_seconds, VALUES(watched_seconds)), completed_at = COALESCE(completed_at, NOW()), views = views + 1'
    )->execute([$user['id'], $lessonId, (int) ($_POST['watched_seconds'] ?? 0)]);

    if (!empty($_SERVER['HTTP_X_REQUESTED_WITH'])) {
        header('Content-Type: application/json');
        echo json_encode(['ok' => true]);
        exit;
    }

    flash('Leccion completada.');
    redirect_to('course', ['id' => $courseId]);
}

function action_review(): void
{
    $user = require_login();
    $courseId = (int) ($_POST['course_id'] ?? 0);
    $progress = course_progress($courseId, (int) $user['id']);
    if (!$progress['complete']) {
        throw new RuntimeException('Termina todas las lecciones antes de calificar.');
    }
    $rating = max(1, min(5, (int) ($_POST['rating'] ?? 0)));
    $comment = trim($_POST['comment'] ?? '');
    if ($comment === '') {
        throw new RuntimeException('El comentario es obligatorio para terminar el curso.');
    }
    db()->prepare(
        'INSERT INTO course_reviews (course_id, user_id, rating, comment) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)'
    )->execute([$courseId, $user['id'], $rating, $comment]);

    db()->prepare(
        'INSERT IGNORE INTO certificates (course_id, user_id, certificate_code) VALUES (?, ?, ?)'
    )->execute([$courseId, $user['id'], certificate_code($courseId, (int) $user['id'])]);

    flash('Gracias por calificar. Tu reconocimiento ya esta listo.');
    redirect_to('certificate', ['course_id' => $courseId]);
}

function render_page(string $page, ?array $currentUser): void
{
    $protectedAdmin = ['admin', 'admin_teachers', 'admin_courses', 'admin_lessons', 'admin_reports'];
    if (in_array($page, $protectedAdmin, true)) {
        $currentUser = require_admin();
    }

    if (in_array($page, ['profile', 'course', 'lesson', 'certificate'], true)) {
        $currentUser = require_login();
    }

    render_header($page, $currentUser);
    match ($page) {
        'login' => view_login(),
        'register' => view_register(),
        'profile' => view_profile($currentUser),
        'course' => view_course($currentUser),
        'lesson' => view_lesson($currentUser),
        'certificate' => view_certificate($currentUser),
        'admin' => view_admin_dashboard(),
        'admin_teachers' => view_admin_teachers(),
        'admin_courses' => view_admin_courses(),
        'admin_lessons' => view_admin_lessons(),
        'admin_reports' => view_admin_reports(),
        default => view_home($currentUser),
    };
    render_footer();
}

function render_header(string $page, ?array $user): void
{
    $theme = $user['theme'] ?? ($_COOKIE['theme'] ?? 'light');
    $flash = flash();
    ?>
    <!doctype html>
    <html lang="es" data-theme="<?= e($theme) ?>">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= APP_NAME ?> | Plataforma educativa</title>
        <link rel="stylesheet" href="/assets/css/styles.css?v=2">
        <style><?php @readfile(__DIR__ . '/assets/css/styles.css'); ?></style>
    </head>
    <body>
    <header class="topbar">
        <a class="brand" href="<?= app_url('home') ?>"><span>UB</span><?= APP_NAME ?></a>
        <nav class="nav">
            <a href="<?= app_url('home') ?>">Cursos</a>
            <?php if (is_admin($user)): ?><a href="<?= app_url('admin') ?>">Admin</a><?php endif; ?>
            <?php if ($user): ?>
                <a href="<?= app_url('profile') ?>">Perfil</a>
                <form method="post" class="inline-form">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="logout">
                    <button class="link-button">Salir</button>
                </form>
            <?php else: ?>
                <a href="<?= app_url('login') ?>">Entrar</a>
                <a class="pill" href="<?= app_url('register') ?>">Registrarse</a>
            <?php endif; ?>
            <button class="icon-button" id="themeToggle" type="button" title="Cambiar tema">&#9680;</button>
        </nav>
    </header>
    <?php if ($flash): ?><div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif; ?>
    <main class="page page-<?= e($page) ?>">
    <?php
}

function render_footer(): void
{
    ?>
    </main>
    <footer class="footer">
        <span><?= APP_NAME ?> - Plataforma de educacion en linea</span>
        <span>PHP + MySQL + JS</span>
    </footer>
    <script src="/assets/js/app.js?v=2"></script>
    <script><?php @readfile(__DIR__ . '/assets/js/app.js'); ?></script>
    </body>
    </html>
    <?php
}

function view_home(?array $user): void
{
    $courses = [];
    $dbError = null;
    try {
        $courses = db()->query(
            'SELECT c.*, t.name AS teacher_name, COALESCE(AVG(r.rating), 0) AS rating, COUNT(DISTINCT r.id) AS reviews,
                    COUNT(DISTINCT l.id) AS lessons
             FROM courses c
             LEFT JOIN teachers t ON t.id = c.teacher_id
             LEFT JOIN course_reviews r ON r.course_id = c.id
             LEFT JOIN lessons l ON l.course_id = c.id
             WHERE c.status = "published"
             GROUP BY c.id
             ORDER BY rating DESC, c.created_at DESC'
        )->fetchAll();
    } catch (Throwable $exception) {
        $dbError = $exception->getMessage();
    }
    ?>
    <section class="hero">
        <div>
            <p class="eyebrow">Plataforma educativa en linea</p>
            <h1>Aprende, avanza y recibe tu reconocimiento digital.</h1>
            <p>Ubam_Plataforma integra cursos por video, profesores especializados, progreso bloqueado por secuencia, calificaciones y certificados para estudiantes.</p>
            <div class="hero-actions">
                <a class="button primary" href="#catalogo">Ver cursos</a>
                <?php if (!$user): ?><a class="button ghost" href="<?= app_url('register') ?>">Crear cuenta</a><?php endif; ?>
            </div>
        </div>
        <div class="hero-panel">
            <strong><?= $dbError ? '3+' : count($courses) ?></strong>
            <span>cursos activos</span>
            <strong>100%</strong>
            <span>responsive</span>
        </div>
    </section>
    <section class="feature-band">
        <article>
            <img src="assets/img-gradient.php?name=Clases%20en%20linea" alt="Cursos en linea">
            <h3>Clases en video</h3>
            <p>Lecciones organizadas por secuencia para que el alumno avance paso a paso.</p>
        </article>
        <article>
            <img src="assets/img-gradient.php?name=Certificado%20digital" alt="Certificado digital">
            <h3>Reconocimiento final</h3>
            <p>Al terminar y calificar el curso, la plataforma genera un certificado descargable.</p>
        </article>
        <article>
            <img src="assets/img-gradient.php?name=Panel%20administrador" alt="Panel administrador">
            <h3>Panel administrador</h3>
            <p>Gestiona profesores, cursos, videos, reportes, comentarios y calificaciones.</p>
        </article>
    </section>
    <?php if ($dbError): ?>
        <section class="db-warning">
            <h2>Falta corregir la conexion a MySQL</h2>
            <p>Hostinger rechazo el usuario o la contrasena. En <strong>public_html/app/config.php</strong> deben coincidir exactamente con la base creada en Hostinger.</p>
            <code>DB_NAME = u310514382_edunova</code>
            <code>DB_USER = u310514382_edunova</code>
            <code>DB_PASS = 3ItQY#=i</code>
            <p>Si en Hostinger pusiste otro nombre, usuario o contrasena, cambia esos mismos datos en el archivo config.php.</p>
        </section>
    <?php endif; ?>
    <section id="catalogo" class="section">
        <div class="section-heading">
            <div>
                <p class="eyebrow">Catalogo</p>
                <h2>Cursos disponibles</h2>
            </div>
        </div>
        <div class="course-grid">
            <?php foreach ($courses as $course): ?>
                <article class="course-card reveal">
                    <div class="course-cover" style="background-image:url('<?= e($course['cover_path'] ?: 'assets/img-gradient.php?name=' . urlencode($course['title'])) ?>')"></div>
                    <div class="course-body">
                        <span class="tag"><?= e($course['category']) ?> &middot; <?= e($course['level']) ?></span>
                        <h3><?= e($course['title']) ?></h3>
                        <p><?= e($course['description']) ?></p>
                        <div class="meta">
                            <span><?= e($course['teacher_name']) ?></span>
                            <span>&#9733; <?= number_format((float) $course['rating'], 1) ?> (<?= (int) $course['reviews'] ?>)</span>
                        </div>
                        <div class="meta">
                            <span><?= (int) $course['lessons'] ?> videos</span>
                            <a href="<?= app_url('course', ['id' => $course['id']]) ?>">Entrar</a>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
            <?php if (!$courses && !$dbError): ?>
                <article class="course-card reveal">
                    <div class="course-cover" style="background-image:url('assets/img-gradient.php?name=Nuevo%20curso')"></div>
                    <div class="course-body">
                        <span class="tag">Cursos</span>
                        <h3>Pronto habra cursos disponibles</h3>
                        <p>El administrador puede crear cursos y subir videos desde el panel.</p>
                    </div>
                </article>
            <?php endif; ?>
        </div>
    </section>
    <?php
}

function view_login(): void
{
    ?>
    <section class="auth-card">
        <h1>Iniciar sesion</h1>
        <p>Usa una cuenta demo para revisar rapido el proyecto.</p>
        <div class="demo-login-grid">
            <button class="demo-login-card" type="button" data-email="admin@ubam.test" data-password="admin123456">
                <strong>Administrador</strong>
                <span>admin@ubam.test</span>
                <small>Contrasena: admin123456</small>
            </button>
            <button class="demo-login-card" type="button" data-email="alumno@ubam.test" data-password="admin123456">
                <strong>Alumno</strong>
                <span>alumno@ubam.test</span>
                <small>Contrasena: admin123456</small>
            </button>
        </div>
        <form method="post" class="form">
            <input type="hidden" name="action" value="login">
            <label>Correo<input id="loginEmail" name="email" type="email" required></label>
            <label>Contrasena<input id="loginPassword" name="password" type="password" required></label>
            <button class="button primary">Entrar</button>
        </form>
    </section>
    <?php
}

function view_register(): void
{
    ?>
    <section class="auth-card">
        <h1>Registro en linea</h1>
        <form method="post" class="form">
            <input type="hidden" name="action" value="register">
            <label>Nombre completo<input name="full_name" required></label>
            <label>Correo<input name="email" type="email" required></label>
            <label>Contrasena<input name="password" type="password" minlength="6" required></label>
            <button class="button primary">Crear cuenta</button>
        </form>
    </section>
    <?php
}

function view_profile(array $user): void
{
    $completedStmt = db()->prepare(
        'SELECT c.id, c.title, c.category, cert.certificate_code, cert.issued_at
         FROM certificates cert
         INNER JOIN courses c ON c.id = cert.course_id
         WHERE cert.user_id = ?
         ORDER BY cert.issued_at DESC'
    );
    $completedStmt->execute([$user['id']]);
    $completedCourses = $completedStmt->fetchAll();
    ?>
    <section class="panel two-cols">
        <div>
            <p class="eyebrow">Perfil</p>
            <h1>Configuracion de cuenta</h1>
            <p>Cambia tu imagen, contrasena y tema de visualizacion.</p>
        </div>
        <form method="post" enctype="multipart/form-data" class="form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="profile">
            <label>Nombre completo<input name="full_name" value="<?= e($user['full_name']) ?>" required></label>
            <label>Tema
                <select name="theme">
                    <option value="light" <?= $user['theme'] === 'light' ? 'selected' : '' ?>>Claro</option>
                    <option value="dark" <?= $user['theme'] === 'dark' ? 'selected' : '' ?>>Oscuro</option>
                </select>
            </label>
            <label>Nueva contrasena<input name="password" type="password" minlength="6" placeholder="Opcional"></label>
            <label>Imagen de perfil<input name="avatar" type="file" accept="image/*" data-preview="#avatarPreview"></label>
            <img id="avatarPreview" class="avatar-preview" src="<?= e($user['avatar_path'] ?: 'assets/img-gradient.php?name=' . urlencode($user['full_name'])) ?>" alt="Avatar">
            <button class="button primary">Guardar cambios</button>
        </form>
    </section>
    <section class="panel certificates-panel">
        <div class="section-heading">
            <div>
                <p class="eyebrow">Reconocimientos</p>
                <h2>Cursos completados</h2>
            </div>
        </div>
        <?php if ($completedCourses): ?>
            <div class="certificate-list">
                <?php foreach ($completedCourses as $course): ?>
                    <article class="certificate-item">
                        <div>
                            <span class="tag"><?= e($course['category']) ?></span>
                            <h3><?= e($course['title']) ?></h3>
                            <p>Codigo: <?= e($course['certificate_code']) ?> &middot; Emitido: <?= e(date('d/m/Y', strtotime($course['issued_at']))) ?></p>
                        </div>
                        <a class="button primary" href="<?= app_url('certificate', ['course_id' => $course['id']]) ?>">Ver certificado</a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php else: ?>
            <p class="empty-state">Aun no tienes cursos completados. Termina un curso, calificalo y aqui aparecera tu certificado.</p>
        <?php endif; ?>
    </section>
    <?php
}

function view_course(array $user): void
{
    $courseId = (int) ($_GET['id'] ?? 0);
    $stmt = db()->prepare('SELECT c.*, t.name AS teacher_name, t.specialty FROM courses c LEFT JOIN teachers t ON t.id = c.teacher_id WHERE c.id = ?');
    $stmt->execute([$courseId]);
    $course = $stmt->fetch();
    if (!$course) {
        echo '<section class="panel"><h1>Curso no encontrado</h1></section>';
        return;
    }

    db()->prepare('INSERT INTO course_views (course_id, user_id, viewed_at) VALUES (?, ?, NOW())')->execute([$courseId, $user['id']]);
    $lessons = db()->prepare('SELECT * FROM lessons WHERE course_id = ? ORDER BY sort_order ASC');
    $lessons->execute([$courseId]);
    $lessons = $lessons->fetchAll();
    $progress = course_progress($courseId, (int) $user['id']);
    $enrolled = db()->prepare('SELECT COUNT(*) FROM enrollments WHERE user_id = ? AND course_id = ?');
    $enrolled->execute([$user['id'], $courseId]);
    $isEnrolled = (int) $enrolled->fetchColumn() > 0;
    ?>
    <section class="course-detail">
        <div class="detail-cover" style="background-image:url('<?= e($course['cover_path'] ?: 'assets/img-gradient.php?name=' . urlencode($course['title'])) ?>')"></div>
        <div class="detail-info">
            <span class="tag"><?= e($course['category']) ?> &middot; <?= e($course['level']) ?></span>
            <h1><?= e($course['title']) ?></h1>
            <p><?= e($course['description']) ?></p>
            <p><strong>Profesor:</strong> <?= e($course['teacher_name']) ?> &middot; <?= e($course['specialty']) ?></p>
            <div class="progress"><span style="width:<?= $progress['percent'] ?>%"></span></div>
            <p><?= $progress['done'] ?> de <?= $progress['total'] ?> lecciones completadas</p>
            <?php if (!$isEnrolled): ?>
                <form method="post">
                    <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                    <input type="hidden" name="action" value="enroll">
                    <input type="hidden" name="course_id" value="<?= $courseId ?>">
                    <button class="button primary">Inscribirme</button>
                </form>
            <?php endif; ?>
        </div>
    </section>
    <section class="section">
        <h2>Lecciones</h2>
        <div class="lesson-list">
            <?php foreach ($lessons as $lesson): $canOpen = $isEnrolled && user_can_open_lesson((int) $lesson['id'], $courseId, (int) $user['id']); ?>
                <a class="lesson-item <?= $canOpen ? '' : 'locked' ?>" href="<?= $canOpen ? app_url('lesson', ['course_id' => $courseId, 'lesson_id' => $lesson['id']]) : '#' ?>">
                    <span><?= (int) $lesson['sort_order'] ?></span>
                    <div><strong><?= e($lesson['title']) ?></strong><small><?= e($lesson['description']) ?></small></div>
                    <em><?= $canOpen ? 'Abrir' : 'Bloqueada' ?></em>
                </a>
            <?php endforeach; ?>
        </div>
        <?php if ($progress['complete'] && !has_reviewed($courseId, (int) $user['id'])): ?>
            <form method="post" class="review-box">
                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                <input type="hidden" name="action" value="review">
                <input type="hidden" name="course_id" value="<?= $courseId ?>">
                <h3>Califica el curso para recibir tu reconocimiento</h3>
                <div class="stars">
                    <?php for ($i = 5; $i >= 1; $i--): ?>
                        <input id="star<?= $i ?>" name="rating" type="radio" value="<?= $i ?>" required><label for="star<?= $i ?>">&#9733;</label>
                    <?php endfor; ?>
                </div>
                <textarea name="comment" rows="4" placeholder="Escribe tu comentario" required></textarea>
                <button class="button primary">Enviar y generar reconocimiento</button>
            </form>
        <?php elseif ($progress['complete']): ?>
            <a class="button primary" href="<?= app_url('certificate', ['course_id' => $courseId]) ?>">Ver reconocimiento</a>
        <?php endif; ?>
    </section>
    <?php
}

function view_lesson(array $user): void
{
    $courseId = (int) ($_GET['course_id'] ?? 0);
    $lessonId = (int) ($_GET['lesson_id'] ?? 0);
    if (!user_can_open_lesson($lessonId, $courseId, (int) $user['id'])) {
        flash('Esa leccion aun esta bloqueada.', 'warning');
        redirect_to('course', ['id' => $courseId]);
    }
    $stmt = db()->prepare('SELECT l.*, c.title AS course_title FROM lessons l INNER JOIN courses c ON c.id = l.course_id WHERE l.id = ? AND l.course_id = ?');
    $stmt->execute([$lessonId, $courseId]);
    $lesson = $stmt->fetch();
    $videoExists = is_file(__DIR__ . '/' . $lesson['video_path']);
    ?>
    <section class="player-shell">
        <div>
            <a href="<?= app_url('course', ['id' => $courseId]) ?>">&larr; Volver al curso</a>
            <h1><?= e($lesson['title']) ?></h1>
            <p><?= e($lesson['course_title']) ?></p>
        </div>
        <?php if ($videoExists): ?>
            <video class="video-player" controls controlsList="nodownload" data-course="<?= $courseId ?>" data-lesson="<?= $lessonId ?>">
                <source src="<?= e($lesson['video_path']) ?>">
                Tu navegador no puede reproducir este video.
            </video>
        <?php else: ?>
            <div class="video-placeholder">
                <strong>Video pendiente de subir</strong>
                <span>Los datos demo incluyen la leccion y su ruta. En el panel administrador puedes subir el archivo real del video.</span>
            </div>
        <?php endif; ?>
        <form method="post" id="completeLessonForm">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="complete_lesson">
            <input type="hidden" name="course_id" value="<?= $courseId ?>">
            <input type="hidden" name="lesson_id" value="<?= $lessonId ?>">
            <input type="hidden" name="watched_seconds" value="0">
            <button class="button primary">Marcar como completada</button>
        </form>
    </section>
    <?php
}

function view_certificate(array $user): void
{
    $courseId = (int) ($_GET['course_id'] ?? 0);
    $progress = course_progress($courseId, (int) $user['id']);
    if (!$progress['complete'] || !has_reviewed($courseId, (int) $user['id'])) {
        flash('Termina y califica el curso para generar tu reconocimiento.', 'warning');
        redirect_to('course', ['id' => $courseId]);
    }
    $stmt = db()->prepare('SELECT c.title, cert.certificate_code, cert.issued_at FROM certificates cert INNER JOIN courses c ON c.id = cert.course_id WHERE cert.course_id = ? AND cert.user_id = ?');
    $stmt->execute([$courseId, $user['id']]);
    $cert = $stmt->fetch();
    ?>
    <section class="certificate-tools">
        <button class="button primary" onclick="window.print()">Guardar como PDF</button>
        <button class="button ghost" id="downloadCertificate">Descargar PNG</button>
    </section>
    <section class="certificate" id="certificateCard">
        <p class="eyebrow">Reconocimiento oficial</p>
        <h1><?= APP_NAME ?></h1>
        <p>Otorga el presente reconocimiento a</p>
        <h2><?= e($user['full_name']) ?></h2>
        <p>por concluir satisfactoriamente el curso</p>
        <h3><?= e($cert['title']) ?></h3>
        <div class="certificate-row">
            <span>Codigo: <?= e($cert['certificate_code']) ?></span>
            <span>Fecha: <?= e(date('d/m/Y', strtotime($cert['issued_at']))) ?></span>
        </div>
    </section>
    <?php
}

function view_admin_dashboard(): void
{
    $stats = [
        'courses' => db()->query('SELECT COUNT(*) FROM courses')->fetchColumn(),
        'users' => db()->query('SELECT COUNT(*) FROM users WHERE role = "user"')->fetchColumn(),
        'views' => db()->query('SELECT COUNT(*) FROM course_views')->fetchColumn(),
        'reviews' => db()->query('SELECT COUNT(*) FROM course_reviews')->fetchColumn(),
    ];
    ?>
    <section class="admin-layout">
        <?php admin_menu(); ?>
        <div class="admin-content">
            <h1>Panel de administrador</h1>
            <div class="stat-grid">
                <?php foreach ($stats as $label => $value): ?><div class="stat"><strong><?= (int) $value ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}

function admin_menu(): void
{
    ?>
    <aside class="admin-menu">
        <a href="<?= app_url('admin') ?>">Resumen</a>
        <a href="<?= app_url('admin_teachers') ?>">Profesores</a>
        <a href="<?= app_url('admin_courses') ?>">Cursos</a>
        <a href="<?= app_url('admin_reports') ?>">Reportes</a>
    </aside>
    <?php
}

function view_admin_teachers(): void
{
    $teachers = db()->query('SELECT * FROM teachers ORDER BY created_at DESC')->fetchAll();
    ?>
    <section class="admin-layout"><?php admin_menu(); ?><div class="admin-content">
        <h1>Profesores</h1>
        <form method="post" class="form compact">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="teacher">
            <input name="name" placeholder="Nombre" required>
            <input name="email" type="email" placeholder="Correo" required>
            <input name="specialty" placeholder="Especialidad" required>
            <button class="button primary">Dar de alta</button>
        </form>
        <div class="table-wrap"><table><tr><th>Nombre</th><th>Correo</th><th>Especialidad</th><th>Estado</th><th>Acciones</th></tr>
            <?php foreach ($teachers as $teacher): ?>
                <tr>
                    <td><?= e($teacher['name']) ?></td>
                    <td><?= e($teacher['email']) ?></td>
                    <td><?= e($teacher['specialty']) ?></td>
                    <td><span class="status-badge <?= ($teacher['status'] ?? 'active') === 'blocked' ? 'blocked' : 'active' ?>"><?= ($teacher['status'] ?? 'active') === 'blocked' ? 'Bloqueado' : 'Activo' ?></span></td>
                    <td>
                        <div class="row-actions">
                            <button class="mini-button" type="button" data-modal-open="teacher-<?= (int) $teacher['id'] ?>">Modificar</button>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="teacher_status">
                                <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                                <input type="hidden" name="status" value="<?= ($teacher['status'] ?? 'active') === 'blocked' ? 'active' : 'blocked' ?>">
                                <button class="mini-button warning"><?= ($teacher['status'] ?? 'active') === 'blocked' ? 'Activar' : 'Bloquear' ?></button>
                            </form>
                            <form method="post" onsubmit="return confirm('Eliminar este profesor?');">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="teacher_delete">
                                <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                                <button class="mini-button danger">Eliminar</button>
                            </form>
                        </div>
                        <div class="inline-modal" id="teacher-<?= (int) $teacher['id'] ?>">
                            <form method="post" class="form">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="teacher_update">
                                <input type="hidden" name="teacher_id" value="<?= (int) $teacher['id'] ?>">
                                <input name="name" value="<?= e($teacher['name']) ?>" required>
                                <input name="email" type="email" value="<?= e($teacher['email']) ?>" required>
                                <input name="specialty" value="<?= e($teacher['specialty']) ?>" required>
                                <div class="row-actions">
                                    <button class="mini-button success">Guardar</button>
                                    <button class="mini-button" type="button" data-modal-close="teacher-<?= (int) $teacher['id'] ?>">Cancelar</button>
                                </div>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    </div></section>
    <?php
}

function view_admin_courses(): void
{
    $teachers = db()->query('SELECT * FROM teachers WHERE status = "active" ORDER BY name')->fetchAll();
    $courses = db()->query('SELECT c.*, t.name teacher_name FROM courses c LEFT JOIN teachers t ON t.id = c.teacher_id ORDER BY c.created_at DESC')->fetchAll();
    ?>
    <section class="admin-layout"><?php admin_menu(); ?><div class="admin-content">
        <h1>Cursos</h1>
        <form method="post" enctype="multipart/form-data" class="form grid-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="course">
            <input name="title" placeholder="Nombre del curso" required>
            <select name="teacher_id" required><?php foreach ($teachers as $teacher): ?><option value="<?= $teacher['id'] ?>"><?= e($teacher['name']) ?></option><?php endforeach; ?></select>
            <input name="category" placeholder="Categoria" required>
            <select name="level"><option>Inicial</option><option>Intermedio</option><option>Avanzado</option></select>
            <select name="status"><option value="published">Publicado</option><option value="draft">Borrador</option></select>
            <input name="cover" type="file" accept="image/*">
            <textarea name="description" placeholder="Descripcion del curso" required></textarea>
            <button class="button primary">Crear curso</button>
        </form>
        <div class="table-wrap"><table><tr><th>Curso</th><th>Profesor</th><th>Estado</th><th>Videos</th><th>Acciones</th></tr>
            <?php foreach ($courses as $course): ?>
                <tr>
                    <td><?= e($course['title']) ?></td>
                    <td><?= e($course['teacher_name']) ?></td>
                    <td><span class="status-badge <?= $course['status'] === 'published' ? 'active' : 'blocked' ?>"><?= $course['status'] === 'published' ? 'Activo' : 'Bloqueado' ?></span></td>
                    <td><a href="<?= app_url('admin_lessons', ['course_id' => $course['id']]) ?>">Administrar</a></td>
                    <td>
                        <div class="row-actions">
                            <button class="mini-button" type="button" data-modal-open="course-<?= (int) $course['id'] ?>">Modificar</button>
                            <form method="post">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="course_status">
                                <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                                <input type="hidden" name="status" value="<?= $course['status'] === 'published' ? 'draft' : 'published' ?>">
                                <button class="mini-button warning"><?= $course['status'] === 'published' ? 'Bloquear' : 'Activar' ?></button>
                            </form>
                            <form method="post" onsubmit="return confirm('Eliminar este curso? Tambien se eliminaran videos, avances y calificaciones.');">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="course_delete">
                                <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                                <button class="mini-button danger">Eliminar</button>
                            </form>
                        </div>
                        <div class="inline-modal wide" id="course-<?= (int) $course['id'] ?>">
                            <form method="post" enctype="multipart/form-data" class="form grid-form">
                                <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
                                <input type="hidden" name="action" value="course_update">
                                <input type="hidden" name="course_id" value="<?= (int) $course['id'] ?>">
                                <input name="title" value="<?= e($course['title']) ?>" required>
                                <select name="teacher_id" required><?php foreach ($teachers as $teacher): ?><option value="<?= $teacher['id'] ?>" <?= (int) $teacher['id'] === (int) $course['teacher_id'] ? 'selected' : '' ?>><?= e($teacher['name']) ?></option><?php endforeach; ?></select>
                                <input name="category" value="<?= e($course['category']) ?>" required>
                                <select name="level">
                                    <?php foreach (['Inicial', 'Intermedio', 'Avanzado'] as $level): ?><option <?= $course['level'] === $level ? 'selected' : '' ?>><?= e($level) ?></option><?php endforeach; ?>
                                </select>
                                <select name="status">
                                    <option value="published" <?= $course['status'] === 'published' ? 'selected' : '' ?>>Publicado</option>
                                    <option value="draft" <?= $course['status'] === 'draft' ? 'selected' : '' ?>>Bloqueado</option>
                                </select>
                                <input name="cover" type="file" accept="image/*">
                                <textarea name="description" required><?= e($course['description']) ?></textarea>
                                <div class="row-actions">
                                    <button class="mini-button success">Guardar</button>
                                    <button class="mini-button" type="button" data-modal-close="course-<?= (int) $course['id'] ?>">Cancelar</button>
                                </div>
                            </form>
                        </div>
                    </td>
                </tr>
            <?php endforeach; ?>
        </table></div>
    </div></section>
    <?php
}

function view_admin_lessons(): void
{
    $courseId = (int) ($_GET['course_id'] ?? 0);
    $course = db()->prepare('SELECT * FROM courses WHERE id = ?');
    $course->execute([$courseId]);
    $course = $course->fetch();
    $lessons = db()->prepare('SELECT * FROM lessons WHERE course_id = ? ORDER BY sort_order');
    $lessons->execute([$courseId]);
    ?>
    <section class="admin-layout"><?php admin_menu(); ?><div class="admin-content">
        <h1>Videos: <?= e($course['title'] ?? 'Curso') ?></h1>
        <form method="post" enctype="multipart/form-data" class="form grid-form">
            <input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
            <input type="hidden" name="action" value="lesson">
            <input type="hidden" name="course_id" value="<?= $courseId ?>">
            <input name="title" placeholder="Titulo de la leccion" required>
            <input name="sort_order" type="number" min="1" value="1" required>
            <input name="duration_seconds" type="number" min="0" placeholder="Duracion en segundos">
            <input name="video" type="file" accept="video/mp4,video/webm,video/ogg" required>
            <textarea name="description" placeholder="Descripcion breve"></textarea>
            <button class="button primary">Subir video</button>
        </form>
        <div class="lesson-list">
            <?php foreach ($lessons as $lesson): ?><div class="lesson-item"><span><?= (int) $lesson['sort_order'] ?></span><div><strong><?= e($lesson['title']) ?></strong><small><?= e($lesson['video_path']) ?></small></div></div><?php endforeach; ?>
        </div>
    </div></section>
    <?php
}

function view_admin_reports(): void
{
    $reports = db()->query(
        'SELECT c.id, c.title, COUNT(DISTINCT cv.id) AS views, COALESCE(AVG(r.rating), 0) AS rating, COUNT(DISTINCT r.id) AS reviews
         FROM courses c
         LEFT JOIN course_views cv ON cv.course_id = c.id
         LEFT JOIN course_reviews r ON r.course_id = c.id
         GROUP BY c.id
         ORDER BY rating DESC, reviews DESC, views DESC'
    )->fetchAll();
    $videoViews = db()->query(
        'SELECT c.title AS course_title, l.title AS lesson_title, l.sort_order,
                COALESCE(SUM(lp.views), 0) AS views,
                COUNT(DISTINCT lp.user_id) AS students_completed
         FROM lessons l
         INNER JOIN courses c ON c.id = l.course_id
         LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id
         GROUP BY l.id
         ORDER BY c.title, l.sort_order'
    )->fetchAll();
    $comments = db()->query(
        'SELECT c.title AS course_title, u.full_name, r.rating, r.comment, r.created_at
         FROM course_reviews r
         INNER JOIN courses c ON c.id = r.course_id
         INNER JOIN users u ON u.id = r.user_id
         ORDER BY r.created_at DESC'
    )->fetchAll();
    ?>
    <section class="admin-layout"><?php admin_menu(); ?><div class="admin-content">
        <h1>Reportes</h1>
        <h2>Cursos mas aceptados por la comunidad</h2>
        <p class="admin-note">Ordenado por calificacion, comentarios y visualizaciones.</p>
        <div class="table-wrap"><table><tr><th>Curso</th><th>Visualizaciones del curso</th><th>Calificacion promedio</th><th>Comentarios</th></tr>
            <?php foreach ($reports as $row): ?><tr><td><?= e($row['title']) ?></td><td><?= (int) $row['views'] ?></td><td>&#9733; <?= number_format((float) $row['rating'], 1) ?></td><td><?= (int) $row['reviews'] ?></td></tr><?php endforeach; ?>
        </table></div>
        <h2>Visualizaciones de videos</h2>
        <div class="table-wrap"><table><tr><th>Curso</th><th>Secuencia</th><th>Video</th><th>Visualizaciones</th><th>Usuarios que completaron</th></tr>
            <?php foreach ($videoViews as $row): ?><tr><td><?= e($row['course_title']) ?></td><td><?= (int) $row['sort_order'] ?></td><td><?= e($row['lesson_title']) ?></td><td><?= (int) $row['views'] ?></td><td><?= (int) $row['students_completed'] ?></td></tr><?php endforeach; ?>
        </table></div>
        <h2>Calificaciones y comentarios</h2>
        <div class="review-report-grid">
            <?php foreach ($comments as $row): ?>
                <article class="review-report-card">
                    <div class="meta"><strong><?= e($row['course_title']) ?></strong><span>&#9733; <?= (int) $row['rating'] ?></span></div>
                    <p><?= e($row['comment']) ?></p>
                    <small><?= e($row['full_name']) ?> &middot; <?= e(date('d/m/Y', strtotime($row['created_at']))) ?></small>
                </article>
            <?php endforeach; ?>
            <?php if (!$comments): ?><p class="empty-state">Aun no hay comentarios registrados.</p><?php endif; ?>
        </div>
    </div></section>
    <?php
}

function render_install_page(?Throwable $exception): void
{
    ?>
    <!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><link rel="stylesheet" href="/assets/css/styles.css?v=2"><style><?php @readfile(__DIR__ . '/assets/css/styles.css'); ?></style><title>Instalar <?= APP_NAME ?></title></head>
    <body><main class="page"><section class="auth-card"><h1>Falta instalar la base de datos</h1><p>Importa <code>database/hostinger_import.sql</code> desde phpMyAdmin en la base que creaste en Hostinger.</p><p>Edita <code>public_html/app/config.php</code> si tu usuario o contrasena de MySQL son diferentes.</p><small><?= e($exception ? $exception->getMessage() : '') ?></small></section></main></body></html>
    <?php
}

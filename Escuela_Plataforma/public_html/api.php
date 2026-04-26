<?php
declare(strict_types=1);

require_once __DIR__ . '/app/helpers.php';

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

try {
    $action = $_GET['action'] ?? $_POST['action'] ?? '';
    $method = $_SERVER['REQUEST_METHOD'];
    $input = api_input();

    match ($action) {
        'login' => api_login($input),
        'register' => api_register($input),
        'logout' => api_logout(),
        'me' => api_me(),
        'profile' => api_profile($input),
        'courses' => api_courses(),
        'course' => api_course((int) ($_GET['id'] ?? $input['course_id'] ?? 0)),
        'enroll' => api_enroll($input),
        'complete-lesson' => api_complete_lesson($input),
        'review' => api_review($input),
        'certificate' => api_certificate((int) ($_GET['course_id'] ?? $input['course_id'] ?? 0)),
        default => api_error('Endpoint no encontrado.', 404),
    };
} catch (Throwable $exception) {
    api_error($exception->getMessage(), 500);
}

function api_input(): array
{
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input') ?: '{}';
        $data = json_decode($raw, true);
        return is_array($data) ? $data : [];
    }

    return array_merge($_POST, $_GET);
}

function api_response(array $data = [], int $status = 200): never
{
    http_response_code($status);
    echo json_encode(['ok' => true] + $data, JSON_UNESCAPED_SLASHES);
    exit;
}

function api_error(string $message, int $status = 400): never
{
    http_response_code($status);
    echo json_encode(['ok' => false, 'error' => $message], JSON_UNESCAPED_SLASHES);
    exit;
}

function bearer_token(): ?string
{
    $header = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/Bearer\s+(.+)/i', $header, $matches)) {
        return trim($matches[1]);
    }
    return null;
}

function api_user_optional(): ?array
{
    $token = bearer_token();
    if (!$token) {
        return null;
    }

    $stmt = db()->prepare(
        'SELECT u.* FROM api_tokens t
         INNER JOIN users u ON u.id = t.user_id
         WHERE t.token_hash = ? AND t.expires_at > NOW()
         LIMIT 1'
    );
    $stmt->execute([hash('sha256', $token)]);
    return $stmt->fetch() ?: null;
}

function api_user(): array
{
    $user = api_user_optional();
    if (!$user) {
        api_error('Token invalido o expirado.', 401);
    }
    return $user;
}

function public_url(?string $path): ?string
{
    if (!$path) {
        return null;
    }

    if (preg_match('/^https?:\/\//', $path)) {
        return $path;
    }

    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $base = rtrim(str_replace('\\', '/', dirname($_SERVER['SCRIPT_NAME'] ?? '/')), '/');
    return $scheme . '://' . $host . ($base ? $base : '') . '/' . ltrim($path, '/');
}

function user_payload(array $user): array
{
    return [
        'id' => (int) $user['id'],
        'full_name' => $user['full_name'],
        'email' => $user['email'],
        'role' => $user['role'],
        'theme' => $user['theme'],
        'avatar_url' => public_url($user['avatar_path']),
    ];
}

function create_api_token(int $userId): string
{
    $token = bin2hex(random_bytes(32));
    db()->prepare('INSERT INTO api_tokens (user_id, token_hash, expires_at) VALUES (?, ?, DATE_ADD(NOW(), INTERVAL 30 DAY))')
        ->execute([$userId, hash('sha256', $token)]);
    return $token;
}

function api_login(array $input): never
{
    $email = trim((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');
    $stmt = db()->prepare('SELECT * FROM users WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($password, $user['password_hash'])) {
        api_error('Correo o contrasena incorrectos.', 401);
    }

    api_response([
        'token' => create_api_token((int) $user['id']),
        'user' => user_payload($user),
    ]);
}

function api_register(array $input): never
{
    $name = trim((string) ($input['full_name'] ?? ''));
    $email = trim((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
        api_error('Datos invalidos. La contrasena debe tener minimo 6 caracteres.');
    }

    $stmt = db()->prepare('INSERT INTO users (full_name, email, password_hash, role) VALUES (?, ?, ?, "user")');
    $stmt->execute([$name, $email, password_hash($password, PASSWORD_DEFAULT)]);
    $userId = (int) db()->lastInsertId();
    $userStmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $userStmt->execute([$userId]);

    api_response([
        'token' => create_api_token($userId),
        'user' => user_payload($userStmt->fetch()),
    ], 201);
}

function api_logout(): never
{
    $token = bearer_token();
    if ($token) {
        db()->prepare('DELETE FROM api_tokens WHERE token_hash = ?')->execute([hash('sha256', $token)]);
    }
    api_response(['message' => 'Sesion cerrada.']);
}

function api_me(): never
{
    api_response(['user' => user_payload(api_user())]);
}

function api_profile(array $input): never
{
    $user = api_user();
    $name = trim((string) ($input['full_name'] ?? $user['full_name']));
    $theme = (($input['theme'] ?? $user['theme']) === 'dark') ? 'dark' : 'light';
    $password = (string) ($input['password'] ?? '');
    $avatar = upload_file('avatar', UPLOAD_AVATAR_DIR, PUBLIC_AVATAR_PATH, ['jpg', 'jpeg', 'png', 'webp']);

    if ($name === '') {
        api_error('El nombre no puede quedar vacio.');
    }

    if ($password !== '') {
        if (strlen($password) < 6) {
            api_error('La contrasena debe tener minimo 6 caracteres.');
        }
        db()->prepare('UPDATE users SET full_name = ?, theme = ?, avatar_path = COALESCE(?, avatar_path), password_hash = ? WHERE id = ?')
            ->execute([$name, $theme, $avatar, password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    } else {
        db()->prepare('UPDATE users SET full_name = ?, theme = ?, avatar_path = COALESCE(?, avatar_path) WHERE id = ?')
            ->execute([$name, $theme, $avatar, $user['id']]);
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ?');
    $stmt->execute([$user['id']]);
    api_response(['user' => user_payload($stmt->fetch())]);
}

function api_courses(): never
{
    $stmt = db()->query(
        'SELECT c.*, t.name AS teacher_name, t.specialty,
                COALESCE(AVG(r.rating), 0) AS rating,
                COUNT(DISTINCT r.id) AS reviews,
                COUNT(DISTINCT l.id) AS lessons
         FROM courses c
         LEFT JOIN teachers t ON t.id = c.teacher_id
         LEFT JOIN course_reviews r ON r.course_id = c.id
         LEFT JOIN lessons l ON l.course_id = c.id
         WHERE c.status = "published"
         GROUP BY c.id
         ORDER BY rating DESC, c.created_at DESC'
    );

    $courses = array_map('course_payload', $stmt->fetchAll());
    api_response(['courses' => $courses]);
}

function course_payload(array $course): array
{
    return [
        'id' => (int) $course['id'],
        'title' => $course['title'],
        'description' => $course['description'],
        'category' => $course['category'],
        'level' => $course['level'],
        'teacher_name' => $course['teacher_name'] ?? null,
        'teacher_specialty' => $course['specialty'] ?? null,
        'cover_url' => public_url($course['cover_path'] ?: 'assets/img-gradient.php?name=' . rawurlencode($course['title'])),
        'rating' => round((float) ($course['rating'] ?? 0), 1),
        'reviews' => (int) ($course['reviews'] ?? 0),
        'lessons_count' => (int) ($course['lessons'] ?? 0),
    ];
}

function api_course(int $courseId): never
{
    if ($courseId <= 0) {
        api_error('Curso invalido.');
    }

    $user = api_user_optional();
    $stmt = db()->prepare(
        'SELECT c.*, t.name AS teacher_name, t.specialty,
                COALESCE(AVG(r.rating), 0) AS rating,
                COUNT(DISTINCT r.id) AS reviews,
                COUNT(DISTINCT l.id) AS lessons
         FROM courses c
         LEFT JOIN teachers t ON t.id = c.teacher_id
         LEFT JOIN course_reviews r ON r.course_id = c.id
         LEFT JOIN lessons l ON l.course_id = c.id
         WHERE c.id = ? AND c.status = "published"
         GROUP BY c.id'
    );
    $stmt->execute([$courseId]);
    $course = $stmt->fetch();
    if (!$course) {
        api_error('Curso no encontrado.', 404);
    }

    db()->prepare('INSERT INTO course_views (course_id, user_id, viewed_at) VALUES (?, ?, NOW())')
        ->execute([$courseId, $user['id'] ?? null]);

    $lessonsStmt = db()->prepare('SELECT * FROM lessons WHERE course_id = ? ORDER BY sort_order');
    $lessonsStmt->execute([$courseId]);
    $progress = $user ? course_progress($courseId, (int) $user['id']) : ['done' => 0, 'total' => 0, 'percent' => 0, 'complete' => false];
    $lessons = [];

    foreach ($lessonsStmt->fetchAll() as $lesson) {
        $canOpen = $user ? user_can_open_lesson((int) $lesson['id'], $courseId, (int) $user['id']) : false;
        $lessons[] = [
            'id' => (int) $lesson['id'],
            'title' => $lesson['title'],
            'description' => $lesson['description'],
            'sort_order' => (int) $lesson['sort_order'],
            'duration_seconds' => (int) $lesson['duration_seconds'],
            'video_url' => $canOpen ? public_url($lesson['video_path']) : null,
            'is_locked' => !$canOpen,
        ];
    }

    api_response([
        'course' => course_payload($course),
        'progress' => $progress,
        'lessons' => $lessons,
    ]);
}

function api_enroll(array $input): never
{
    $user = api_user();
    $courseId = (int) ($input['course_id'] ?? 0);
    db()->prepare('INSERT IGNORE INTO enrollments (user_id, course_id) VALUES (?, ?)')->execute([$user['id'], $courseId]);
    api_response(['message' => 'Inscripcion registrada.']);
}

function api_complete_lesson(array $input): never
{
    $user = api_user();
    $courseId = (int) ($input['course_id'] ?? 0);
    $lessonId = (int) ($input['lesson_id'] ?? 0);

    if (!user_can_open_lesson($lessonId, $courseId, (int) $user['id'])) {
        api_error('Completa las lecciones anteriores primero.', 403);
    }

    db()->prepare(
        'INSERT INTO lesson_progress (user_id, lesson_id, watched_seconds, completed_at, views)
         VALUES (?, ?, ?, NOW(), 1)
         ON DUPLICATE KEY UPDATE watched_seconds = GREATEST(watched_seconds, VALUES(watched_seconds)), completed_at = COALESCE(completed_at, NOW()), views = views + 1'
    )->execute([$user['id'], $lessonId, (int) ($input['watched_seconds'] ?? 0)]);

    api_response(['progress' => course_progress($courseId, (int) $user['id'])]);
}

function api_review(array $input): never
{
    $user = api_user();
    $courseId = (int) ($input['course_id'] ?? 0);
    $progress = course_progress($courseId, (int) $user['id']);
    if (!$progress['complete']) {
        api_error('Termina todas las lecciones antes de calificar.', 403);
    }

    $rating = max(1, min(5, (int) ($input['rating'] ?? 0)));
    $comment = trim((string) ($input['comment'] ?? ''));
    if ($comment === '') {
        api_error('El comentario es obligatorio.');
    }

    db()->prepare(
        'INSERT INTO course_reviews (course_id, user_id, rating, comment) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE rating = VALUES(rating), comment = VALUES(comment)'
    )->execute([$courseId, $user['id'], $rating, $comment]);
    db()->prepare('INSERT IGNORE INTO certificates (course_id, user_id, certificate_code) VALUES (?, ?, ?)')
        ->execute([$courseId, $user['id'], certificate_code($courseId, (int) $user['id'])]);

    api_certificate($courseId);
}

function api_certificate(int $courseId): never
{
    $user = api_user();
    $progress = course_progress($courseId, (int) $user['id']);
    if (!$progress['complete'] || !has_reviewed($courseId, (int) $user['id'])) {
        api_error('El certificado requiere terminar y calificar el curso.', 403);
    }

    $stmt = db()->prepare(
        'SELECT c.title, cert.certificate_code, cert.issued_at
         FROM certificates cert
         INNER JOIN courses c ON c.id = cert.course_id
         WHERE cert.course_id = ? AND cert.user_id = ?'
    );
    $stmt->execute([$courseId, $user['id']]);
    $certificate = $stmt->fetch();

    api_response([
        'certificate' => [
            'student_name' => $user['full_name'],
            'course_title' => $certificate['title'],
            'certificate_code' => $certificate['certificate_code'],
            'issued_at' => $certificate['issued_at'],
            'web_url' => public_url('index.php?page=certificate&course_id=' . $courseId),
        ],
    ]);
}

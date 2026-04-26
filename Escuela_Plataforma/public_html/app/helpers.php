<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    $pdo = new PDO($dsn, DB_USER, DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $pdo;
}

function app_url(string $page = 'home', array $params = []): string
{
    $params = array_merge(['page' => $page], $params);
    return 'index.php?' . http_build_query($params);
}

function redirect_to(string $page, array $params = []): never
{
    header('Location: ' . app_url($page, $params));
    exit;
}

function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

function flash(?string $message = null, string $type = 'success'): ?array
{
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }

    $flash = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $flash;
}

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }

    $stmt = db()->prepare('SELECT * FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$_SESSION['user_id']]);
    return $stmt->fetch() ?: null;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        flash('Inicia sesion para continuar.', 'warning');
        redirect_to('login');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        flash('No tienes permiso para entrar a esa seccion.', 'danger');
        redirect_to('home');
    }
    return $user;
}

function is_admin(?array $user): bool
{
    return $user && $user['role'] === 'admin';
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    $token = $_POST['csrf_token'] ?? '';
    if (!hash_equals($_SESSION['csrf_token'] ?? '', $token)) {
        flash('La sesion expiro. Intenta de nuevo.', 'danger');
        redirect_to('home');
    }
}

function upload_file(string $field, string $targetDir, string $publicPath, array $allowedExtensions): ?string
{
    if (empty($_FILES[$field]['name'])) {
        return null;
    }

    if ($_FILES[$field]['error'] !== UPLOAD_ERR_OK) {
        throw new RuntimeException('No se pudo subir el archivo.');
    }

    $extension = strtolower(pathinfo($_FILES[$field]['name'], PATHINFO_EXTENSION));
    if (!in_array($extension, $allowedExtensions, true)) {
        throw new RuntimeException('Formato no permitido: ' . $extension);
    }

    if (!is_dir($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $name = bin2hex(random_bytes(10)) . '.' . $extension;
    $target = $targetDir . $name;

    if (!move_uploaded_file($_FILES[$field]['tmp_name'], $target)) {
        throw new RuntimeException('No se pudo guardar el archivo.');
    }

    return $publicPath . $name;
}

function course_progress(int $courseId, int $userId): array
{
    $totalStmt = db()->prepare('SELECT COUNT(*) FROM lessons WHERE course_id = ?');
    $totalStmt->execute([$courseId]);
    $total = (int) $totalStmt->fetchColumn();

    $doneStmt = db()->prepare('SELECT COUNT(*) FROM lesson_progress lp INNER JOIN lessons l ON l.id = lp.lesson_id WHERE l.course_id = ? AND lp.user_id = ? AND lp.completed_at IS NOT NULL');
    $doneStmt->execute([$courseId, $userId]);
    $done = (int) $doneStmt->fetchColumn();

    return [
        'total' => $total,
        'done' => $done,
        'percent' => $total > 0 ? (int) floor(($done / $total) * 100) : 0,
        'complete' => $total > 0 && $done >= $total,
    ];
}

function user_can_open_lesson(int $lessonId, int $courseId, int $userId): bool
{
    $stmt = db()->prepare('SELECT sort_order FROM lessons WHERE id = ? AND course_id = ?');
    $stmt->execute([$lessonId, $courseId]);
    $lesson = $stmt->fetch();
    if (!$lesson) {
        return false;
    }

    $previous = db()->prepare(
        'SELECT COUNT(*) FROM lessons l
         LEFT JOIN lesson_progress lp ON lp.lesson_id = l.id AND lp.user_id = ? AND lp.completed_at IS NOT NULL
         WHERE l.course_id = ? AND l.sort_order < ? AND lp.id IS NULL'
    );
    $previous->execute([$userId, $courseId, (int) $lesson['sort_order']]);
    return (int) $previous->fetchColumn() === 0;
}

function has_reviewed(int $courseId, int $userId): bool
{
    $stmt = db()->prepare('SELECT COUNT(*) FROM course_reviews WHERE course_id = ? AND user_id = ?');
    $stmt->execute([$courseId, $userId]);
    return (int) $stmt->fetchColumn() > 0;
}

function certificate_code(int $courseId, int $userId): string
{
    return strtoupper(substr(hash('sha256', $courseId . '-' . $userId . '-' . microtime(true)), 0, 12));
}

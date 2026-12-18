<?php
declare(strict_types=1);

/*
 * Shared bootstrap: config, database, session, auth, CSRF, flash messages and layout.
 */

const APP_DIR = __DIR__ . '/..';
const BLOOM_LEVELS = ['Remember', 'Understand', 'Apply', 'Analyze', 'Evaluate', 'Create'];

date_default_timezone_set('Asia/Kolkata');

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

function cfg(): array
{
    static $config = null;
    return $config ??= require APP_DIR . '/config/config.php';
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $c = cfg()['db'];
        $pdo = new PDO(
            "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4",
            $c['user'],
            $c['pass'],
            [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ]
        );
    }
    return $pdo;
}

function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function redirect(string $to): never
{
    header('Location: ' . $to);
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

function csrf_field(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(16));
    }
    return '<input type="hidden" name="_csrf" value="' . e($_SESSION['csrf']) . '">';
}

function require_csrf(): void
{
    $sent = $_POST['_csrf'] ?? '';
    if (!is_string($sent) || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(419);
        exit('Your form session expired. Go back, reload the page and try again.');
    }
}

function current_user(): ?array
{
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $id = $_SESSION['user_id'] ?? null;
    if (!$id) {
        return null;
    }
    $stmt = db()->prepare('SELECT id, name, email, role, department, active FROM users WHERE id = ?');
    $stmt->execute([(int)$id]);
    $user = $stmt->fetch();
    if (!$user || !$user['active']) {
        unset($_SESSION['user_id']);
        return null;
    }
    $user['id'] = (int)$user['id'];
    return $cached = $user;
}

function require_login(): array
{
    $user = current_user();
    if ($user === null) {
        redirect('login.php');
    }
    return $user;
}

function require_admin(): array
{
    $user = require_login();
    if ($user['role'] !== 'admin') {
        http_response_code(403);
        exit('Forbidden: administrators only.');
    }
    return $user;
}

function fetch_course(int $id): ?array
{
    $stmt = db()->prepare('SELECT * FROM courses WHERE id = ?');
    $stmt->execute([$id]);
    $course = $stmt->fetch();
    return $course ?: null;
}

/** Admins can access every course; faculty only the courses they own. */
function can_access_course(array $user, array $course): bool
{
    return $user['role'] === 'admin' || (int)$course['faculty_id'] === $user['id'];
}

function nav_links(array $user): array
{
    $links = [
        ['dashboard.php', 'Dashboard'],
        ['courses.php', 'Courses'],
        ['todo.php', 'My To-Do'],
    ];
    if ($user['role'] === 'admin') {
        $links[] = ['admin_users.php', 'Faculty'];
        $links[] = ['admin_po.php', 'Program Outcomes'];
        $links[] = ['admin_settings.php', 'AI Settings'];
    }
    return $links;
}

function render_header(string $title, ?array $user = null): void
{
    $page = basename((string)($_SERVER['SCRIPT_NAME'] ?? ''));
    $appName = cfg()['app_name'];
    ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · <?= e($appName) ?></title>
<link rel="stylesheet" href="assets/style.css">
</head>
<body>
<?php if ($user): ?>
<header class="topbar">
    <a class="brand" href="dashboard.php"><?= e($appName) ?></a>
    <nav>
        <?php foreach (nav_links($user) as [$href, $label]): ?>
            <a href="<?= e($href) ?>" class="<?= $page === $href ? 'active' : '' ?>"><?= e($label) ?></a>
        <?php endforeach; ?>
    </nav>
    <div class="who"><?= e($user['name']) ?> · <?= e(ucfirst($user['role'])) ?> · <a href="logout.php">Logout</a></div>
</header>
<?php endif; ?>
<main class="container">
<?php foreach (take_flashes() as [$type, $message]): ?>
    <div class="flash <?= e($type) ?>"><?= e($message) ?></div>
<?php endforeach; ?>
<?php
}

function render_footer(): void
{
    ?>
</main>
<footer class="footer">Outcome-Based Education Mapper · PHP + MySQL</footer>
</body>
</html>
<?php
}

function bloom_select(string $name, ?string $selected): string
{
    $html = '<select name="' . e($name) . '"><option value="">—</option>';
    foreach (BLOOM_LEVELS as $level) {
        $html .= '<option value="' . e($level) . '"' . ($selected === $level ? ' selected' : '') . '>'
            . e($level) . '</option>';
    }
    return $html . '</select>';
}

require_once __DIR__ . '/settings.php';

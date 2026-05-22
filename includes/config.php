<?php
// ==========================================================
// includes/config.php
// ==========================================================

define('DB_HOST', 'mysql.railway.internal');
define('DB_NAME', 'railway');
define('DB_USER', 'root');   // change if needed
define('DB_PASS', 'rEcoZnuTvKDKYSYcIQZEyRDYKLcGqavk');       // change if needed
define('DB_PORT', '3306');

define('APP_NAME',    'AttendTrack');
define('SESSION_KEY', 'at_session_v1');

function db(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            DB_HOST, DB_PORT, DB_NAME
        );
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    }
    return $pdo;
}

function json_ok(mixed $data = null, string $message = 'success'): never {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok', 'message' => $message, 'data' => $data]);
    exit;
}

function json_err(string $message, int $code = 400): never {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode(['status' => 'error', 'message' => $message, 'data' => null]);
    exit;
}

function body(): array {
    $raw = file_get_contents('php://input');
    return json_decode($raw, true) ?? [];
}

function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_name(SESSION_KEY);
        session_start();
    }
}

function auth_student(): array {
    start_session();
    if (empty($_SESSION['student_id'])) json_err('Unauthenticated.', 401);
    $stmt = db()->prepare(
        'SELECT id, first_name, last_name, email, reg_number, course, year_of_study, status
         FROM students WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$_SESSION['student_id']]);
    $user = $stmt->fetch();
    if (!$user) json_err('Unauthenticated.', 401);
    return $user;
}

function auth_lecturer(): array {
    start_session();
    if (empty($_SESSION['lecturer_id'])) json_err('Unauthenticated.', 401);
    $stmt = db()->prepare(
        'SELECT id, full_name, email, department, phone, status
         FROM lecturers WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$_SESSION['lecturer_id']]);
    $user = $stmt->fetch();
    if (!$user) json_err('Unauthenticated.', 401);
    return $user;
}

function auth_admin(): array {
    start_session();
    if (empty($_SESSION['admin_id'])) json_err('Unauthenticated.', 401);
    $stmt = db()->prepare(
        'SELECT id, full_name, email FROM admins WHERE id = ? LIMIT 1'
    );
    $stmt->execute([$_SESSION['admin_id']]);
    $user = $stmt->fetch();
    if (!$user) json_err('Unauthenticated.', 401);
    return $user;
}

function generate_code(): string {
    $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    $code  = '';
    for ($i = 0; $i < 6; $i++) {
        $code .= $chars[random_int(0, strlen($chars) - 1)];
    }
    return $code;
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type');
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') exit;
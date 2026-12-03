<?php
// Shared setup: session, auto-installing/upgrading MySQL schema, CSRF & audit helpers.
header('Content-Type: application/json; charset=utf-8');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: same-origin');
header('Cache-Control: no-store');
ini_set('display_errors', '0');
mysqli_report(MYSQLI_REPORT_OFF);

// ---- App settings -------------------------------------------------------
const APP_DEBUG = true;                  // set false in production: hides internal error details
const DEMO_MODE = true;                  // one-click demo logins (Admin / Manager / User). Set false in production
const DEMO_DOMAIN = 'demo.local';        // demo accounts use demo.<role>@demo.local and cannot be signed up manually
const ALLOW_ROLE_CHOICE_ON_SIGNUP = false; // false = public sign-ups are always plain 'user' accounts
const SESSION_IDLE_SECONDS = 1800;       // auto sign-out after 30 minutes of inactivity
const MAX_FAILED_LOGINS = 8;             // failed sign-ins per IP within 15 minutes before temporary lockout

session_name('ROSTER_SID');
session_set_cookie_params([
    'httponly' => true,
    'samesite' => 'Lax',
    'path'     => '/',
    'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
]);
session_start();

// Idle timeout
if (!empty($_SESSION['uid'])) {
    if (time() - (int) ($_SESSION['last'] ?? time()) > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
    } else {
        $_SESSION['last'] = time();
    }
}

function respond(string $code, string $message, array $extra = [], int $http = 200): void {
    http_response_code($http);
    echo json_encode(array_merge(['error' => $code, 'message' => $message], $extra));
    exit;
}

set_exception_handler(function ($e) {
    error_log('[RosterPro] ' . $e->getMessage());
    respond('500', APP_DEBUG ? 'Server error: ' . $e->getMessage() : 'Unexpected server error.', [], 500);
});

// XAMPP defaults. Update if your MySQL root user has a password.
const DB_HOST = 'localhost', DB_USER = 'root', DB_PASS = '', DB_NAME = 'userdata';

$con = @mysqli_connect(DB_HOST, DB_USER, DB_PASS);
if (!$con) respond('500', 'Cannot connect to MySQL. Start MySQL in XAMPP and check api/config.php.', [], 500);
mysqli_set_charset($con, 'utf8mb4');

mysqli_query($con, 'CREATE DATABASE IF NOT EXISTS ' . DB_NAME . ' CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
if (!mysqli_select_db($con, DB_NAME)) respond('500', 'Could not select database.', [], 500);

// Primary users table
mysqli_query($con, "CREATE TABLE IF NOT EXISTS user_det (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(60) NOT NULL,
  email VARCHAR(120) NOT NULL UNIQUE,
  password VARCHAR(255) NOT NULL,
  role ENUM('admin','manager','user') NOT NULL DEFAULT 'user',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  department VARCHAR(60) NOT NULL DEFAULT 'General',
  job_title VARCHAR(80) NOT NULL DEFAULT 'Team Member',
  phone VARCHAR(30) NOT NULL DEFAULT '',
  last_login TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_username (username),
  INDEX idx_role_status (role, status),
  INDEX idx_department (department)
) ENGINE=InnoDB");

// Auto-upgrade any legacy user_det schema safely
$need = [
    'username'   => "VARCHAR(60) NOT NULL DEFAULT ''",
    'email'      => "VARCHAR(120) NOT NULL DEFAULT ''",
    'password'   => "VARCHAR(255) NOT NULL DEFAULT ''",
    'role'       => "ENUM('admin','manager','user') NOT NULL DEFAULT 'user'",
    'status'     => "ENUM('active','inactive') NOT NULL DEFAULT 'active'",
    'department' => "VARCHAR(60) NOT NULL DEFAULT 'General'",
    'job_title'  => "VARCHAR(80) NOT NULL DEFAULT 'Team Member'",
    'phone'      => "VARCHAR(30) NOT NULL DEFAULT ''",
    'last_login' => "TIMESTAMP NULL DEFAULT NULL",
    'created_at' => "TIMESTAMP NULL DEFAULT CURRENT_TIMESTAMP",
];
foreach ($need as $c => $def) {
    $res = mysqli_query($con, "SHOW COLUMNS FROM user_det LIKE '$c'");
    if (!mysqli_num_rows($res)) {
        mysqli_query($con, "ALTER TABLE user_det ADD $c $def");
    } else {
        $col = mysqli_fetch_assoc($res);
        $type = strtolower($col['Type']);
        if ($c === 'password' && $type !== 'varchar(255)') {
            mysqli_query($con, "ALTER TABLE user_det MODIFY password VARCHAR(255) NOT NULL DEFAULT ''");
        }
        if ($c === 'role' && strpos($type, 'manager') === false) {
            mysqli_query($con, "ALTER TABLE user_det MODIFY role ENUM('admin','manager','user') NOT NULL DEFAULT 'user'");
        }
    }
}

// Make sure email is UNIQUE (older tables may lack it). Silently skipped if duplicates already exist.
$ix = mysqli_query($con, "SHOW INDEX FROM user_det WHERE Column_name='email' AND Non_unique=0");
if ($ix && !mysqli_num_rows($ix)) {
    @mysqli_query($con, 'ALTER TABLE user_det ADD UNIQUE KEY uq_email (email)');
}

// Audit logs table
mysqli_query($con, "CREATE TABLE IF NOT EXISTS audit_logs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  actor_id INT UNSIGNED NULL,
  actor_name VARCHAR(60) NOT NULL DEFAULT 'System',
  action VARCHAR(60) NOT NULL,
  target VARCHAR(120) NOT NULL DEFAULT '',
  details VARCHAR(255) NOT NULL DEFAULT '',
  ip_address VARCHAR(45) NOT NULL DEFAULT '',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_created (created_at),
  INDEX idx_audit_action (action)
) ENGINE=InnoDB");

function q(string $sql, string $types = '', ...$p) {
    global $con;
    $s = mysqli_prepare($con, $sql);
    if (!$s) throw new RuntimeException(mysqli_error($con));
    if ($types) mysqli_stmt_bind_param($s, $types, ...$p);
    if (!mysqli_stmt_execute($s)) throw new RuntimeException(mysqli_stmt_error($s));
    return $s;
}

// Safe password check. A stored value is only compared as plain text when it is NOT a hash
// (legacy rows) - otherwise anyone who knew a hash could log in by typing the hash itself.
function check_password(string $plain, string $stored): bool {
    if ($stored === '') return false;
    if (password_get_info($stored)['algo']) return password_verify($plain, $stored);
    return hash_equals($stored, $plain);
}

// Returns an error message when the password is too weak, or null when it is acceptable.
function password_problem(string $pw): ?string {
    if (strlen($pw) < 8) return 'Password must be at least 8 characters.';
    if (!preg_match('/[A-Za-z]/', $pw) || !preg_match('/\d/', $pw)) return 'Password must include at least one letter and one number.';
    return null;
}

function is_demo_email(string $email): bool {
    $suffix = '@' . DEMO_DOMAIN;
    return strlen($email) > strlen($suffix) && strtolower(substr($email, -strlen($suffix))) === $suffix;
}

function client_ip(): string {
    return substr($_SERVER['REMOTE_ADDR'] ?? '127.0.0.1', 0, 45);
}

function log_audit(string $action, string $target = '', string $details = '', ?int $actorId = null, ?string $actorName = null): void {
    $aid = $actorId ?? ($_SESSION['uid'] ?? null);
    $aname = $actorName ?? ($_SESSION['name'] ?? 'System');
    try {
        q(
            'INSERT INTO audit_logs (actor_id, actor_name, action, target, details, ip_address) VALUES (?,?,?,?,?,?)',
            'isssss',
            $aid,
            mb_substr($aname, 0, 60),
            mb_substr($action, 0, 60),
            mb_substr($target, 0, 120),
            mb_substr($details, 0, 255),
            client_ip()
        );
    } catch (Throwable $e) {
        // Non-blocking audit logging
    }
}

function verify_csrf(): void {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && !hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF'] ?? '')) {
        respond('419', 'Session expired. Please refresh the page.', [], 419);
    }
}

function need_login(): void {
    if (empty($_SESSION['uid'])) respond('401', 'Please sign in to continue.', [], 401);
}

function need_role(array $roles): void {
    need_login();
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        respond('403', 'You do not have permission for this action.', [], 403);
    }
    verify_csrf();
}

function need_admin(): void {
    need_role(['admin']);
}

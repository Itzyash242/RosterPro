<?php
require 'config.php';
$a = $_GET['action'] ?? 'me';
// Real administrators only: demo accounts do not count, so first-run setup stays available
$n = (int) mysqli_fetch_row(mysqli_query($con, "SELECT COUNT(*) FROM user_det WHERE role='admin' AND email NOT LIKE '%@" . DEMO_DOMAIN . "'"))[0];

function me_data(): ?array {
    if (empty($_SESSION['uid'])) return null;
    $s = q('SELECT id,username,email,role,status,department,job_title,phone,last_login,created_at FROM user_det WHERE id=?', 'i', $_SESSION['uid']);
    $u = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    if (!$u || $u['status'] !== 'active') {
        $_SESSION = [];
        return null;
    }
    $_SESSION['name'] = $u['username'];
    $_SESSION['role'] = $u['role'];
    $u['csrf'] = $_SESSION['csrf'];
    return $u;
}

function start_session_user(array $u): void {
    session_regenerate_id(true);
    $_SESSION = [
        'uid'  => (int) $u['id'],
        'name' => $u['username'],
        'role' => $u['role'],
        'csrf' => bin2hex(random_bytes(16)),
    ];
}

if ($a === 'me') {
    respond('200', 'OK', ['setup' => $n === 0, 'open_roles' => ALLOW_ROLE_CHOICE_ON_SIGNUP, 'demo' => DEMO_MODE, 'user' => me_data()]);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond('405', 'Use POST.', [], 405);

if ($a === 'logout') {
    if (!empty($_SESSION['uid'])) {
        log_audit('AUTH_LOGOUT', $_SESSION['name'], 'User signed out');
    }
    $_SESSION = [];
    session_destroy();
    respond('000', 'Signed out successfully.');
}

if ($a === 'demo') {
    if (!DEMO_MODE) respond('403', 'Demo mode is disabled on this server.', [], 403);
    $profiles = [
        'admin'   => ['Demo Admin',   'Administrator', 'Executive'],
        'manager' => ['Demo Manager', 'Team Manager',  'Operations'],
        'user'    => ['Demo Member',  'Team Member',   'Engineering'],
    ];
    $dr = $_POST['role'] ?? '';
    if (!isset($profiles[$dr])) respond('422', 'Unknown demo role.', [], 422);
    [$dName, $dTitle, $dDept] = $profiles[$dr];
    $dEmail = 'demo.' . $dr . '@' . DEMO_DOMAIN;

    $s = q('SELECT id FROM user_det WHERE email=?', 's', $dEmail);
    $row = mysqli_fetch_assoc(mysqli_stmt_get_result($s));
    if ($row) {
        $dId = (int) $row['id'];
        q("UPDATE user_det SET role=?, status='active', last_login=NOW() WHERE id=?", 'si', $dr, $dId);
    } else {
        // Random password: demo accounts can only be entered through this action
        q(
            "INSERT INTO user_det (username,email,password,role,department,job_title,last_login) VALUES (?,?,?,?,?,?,NOW())",
            'ssssss',
            $dName, $dEmail, password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT), $dr, $dDept, $dTitle
        );
        $dId = (int) mysqli_insert_id($con);
    }
    start_session_user(['id' => $dId, 'username' => $dName, 'role' => $dr]);
    log_audit('AUTH_DEMO', $dEmail, "Demo session started as $dr", $dId, $dName);
    respond('000', "Demo session started as $dr.", ['user' => me_data()]);
}

$email = strtolower(trim($_POST['email'] ?? ''));
$pw    = $_POST['password'] ?? '';

if ($a === 'setup') {
    $name = trim($_POST['username'] ?? '');
    if ($n > 0) respond('403', 'Initial setup is already complete.', [], 403);
    if ($name === '' || mb_strlen($name) > 60 || !filter_var($email, FILTER_VALIDATE_EMAIL) || password_problem($pw) !== null) {
        respond('005', 'Enter a name (max 60 chars), a valid email, and a password of 8+ characters with a letter and a number.', [], 422);
    }
    $s = q('SELECT id FROM user_det WHERE email=?', 's', $email);
    mysqli_stmt_store_result($s);
    if (mysqli_stmt_num_rows($s)) respond('002', 'This email is already registered.', [], 409);

    q(
        "INSERT INTO user_det (username,email,password,role,department,job_title,last_login) VALUES (?,?,?,'admin','Executive','System Administrator',NOW())",
        'sss',
        $name,
        $email,
        password_hash($pw, PASSWORD_DEFAULT)
    );
    $id = (int) mysqli_insert_id($con);
    start_session_user(['id' => $id, 'username' => $name, 'role' => 'admin']);
    log_audit('ADMIN_SETUP', $email, 'Initial administrator account created', $id, $name);
    respond('000', 'Admin account created.', ['user' => me_data()], 201);
}

if ($a === 'signup') {
    $name = trim($_POST['username'] ?? '');
    $dept = trim($_POST['department'] ?? 'General') ?: 'General';
    $wanted = $_POST['role'] ?? 'user';
    // Public sign-ups are plain users unless ALLOW_ROLE_CHOICE_ON_SIGNUP is enabled (demo setups only)
    $role = (ALLOW_ROLE_CHOICE_ON_SIGNUP && in_array($wanted, ['admin', 'manager', 'user'], true)) ? $wanted : 'user';
    if (is_demo_email($email)) respond('002', 'That email domain is reserved for demo accounts.', [], 422);
    $title = $role === 'admin' ? 'Administrator' : ($role === 'manager' ? 'Team Manager' : 'Team Member');
    if ($name === '' || mb_strlen($name) > 60 || !filter_var($email, FILTER_VALIDATE_EMAIL) || password_problem($pw) !== null) {
        respond('005', 'Enter your full name, a valid email, and a password of 8+ characters (with a letter and a number).', [], 422);
    }
    $s = q('SELECT id FROM user_det WHERE email=?', 's', $email);
    mysqli_stmt_store_result($s);
    if (mysqli_stmt_num_rows($s)) respond('002', 'This email is already registered. Try signing in.', [], 409);

    q(
        "INSERT INTO user_det (username,email,password,role,department,job_title,last_login) VALUES (?,?,?,?,?,?,NOW())",
        'ssssss',
        $name,
        $email,
        password_hash($pw, PASSWORD_DEFAULT),
        $role,
        mb_substr($dept, 0, 60),
        $title
    );
    $id = (int) mysqli_insert_id($con);
    start_session_user(['id' => $id, 'username' => $name, 'role' => $role]);
    log_audit('AUTH_SIGNUP', $email, "Self-service account registered as $role", $id, $name);
    respond('000', 'Account created. Welcome to Roster Pro!', ['user' => me_data()], 201);
}

if ($a === 'login') {
    // Brute-force protection: too many recent failures from this IP
    $s = q("SELECT COUNT(*) FROM audit_logs WHERE action='AUTH_FAILED' AND ip_address=? AND created_at > (NOW() - INTERVAL 15 MINUTE)", 's', client_ip());
    mysqli_stmt_bind_result($s, $fails);
    mysqli_stmt_fetch($s);
    mysqli_stmt_close($s);
    if ($fails >= MAX_FAILED_LOGINS) {
        respond('429', 'Too many failed attempts. Please wait 15 minutes and try again.', [], 429);
    }

    // Match email case-insensitively and check EVERY row with that email
    // (older/legacy tables may contain duplicate rows for the same email).
    $s = q('SELECT id,username,email,password,role,status FROM user_det WHERE LOWER(TRIM(email))=? ORDER BY id DESC', 's', $email);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($s), MYSQLI_ASSOC);
    $u = null;
    foreach ($rows as $row) {
        if (check_password($pw, (string) $row['password'])) { $u = $row; break; }
    }
    if (!$u) {
        // Reason is visible only in the Audit Log, never sent to the client
        $why = $rows ? 'Wrong password (' . count($rows) . ' account row(s) with this email)' : 'No account found with this email';
        log_audit('AUTH_FAILED', $email ?: 'unknown', $why, null, 'Anonymous');
        sleep(1);
        respond('401', 'Incorrect email or password.', [], 401);
    }
    if ($u['status'] !== 'active') {
        log_audit('AUTH_BLOCKED', $u['email'], 'Sign-in refused: account is deactivated', (int) $u['id'], $u['username']);
        respond('403', 'This account is currently deactivated. Contact an administrator.', [], 403);
    }
    // Upgrade legacy plain-text / outdated hashes to the current algorithm
    if (!password_get_info($u['password'])['algo'] || password_needs_rehash($u['password'], PASSWORD_DEFAULT)) {
        q('UPDATE user_det SET password=? WHERE id=?', 'si', password_hash($pw, PASSWORD_DEFAULT), $u['id']);
    }
    q('UPDATE user_det SET last_login=NOW() WHERE id=?', 'i', $u['id']);
    start_session_user($u);
    log_audit('AUTH_LOGIN', $u['email'], 'Signed in successfully', (int) $u['id'], $u['username']);
    respond('000', 'Welcome back.', ['user' => me_data()]);
}

respond('404', 'Unknown action.', [], 404);

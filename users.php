<?php
require 'config.php';
need_login();

$qstr   = trim($_GET['q'] ?? '');
$role   = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';
$dept   = trim($_GET['department'] ?? '');
$sort   = in_array($_GET['sort'] ?? '', ['username', 'email', 'role', 'status', 'department', 'created_at', 'last_login'], true) ? $_GET['sort'] : 'created_at';
$dir    = ($_GET['dir'] ?? 'desc') === 'asc' ? 'ASC' : 'DESC';
$per    = 8;

$where  = [];
$types  = '';
$params = [];

if ($qstr !== '') {
    $where[] = '(username LIKE ? OR email LIKE ? OR job_title LIKE ? OR department LIKE ?)';
    $like = '%' . $qstr . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($role, ['admin', 'manager', 'user'], true)) {
    $where[] = 'role = ?';
    $types .= 's';
    $params[] = $role;
}
if (in_array($status, ['active', 'inactive'], true)) {
    $where[] = 'status = ?';
    $types .= 's';
    $params[] = $status;
}
if ($dept !== '') {
    $where[] = 'department = ?';
    $types .= 's';
    $params[] = $dept;
}

$wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$s = q("SELECT COUNT(*) FROM user_det $wsql", $types, ...$params);
mysqli_stmt_bind_result($s, $total);
mysqli_stmt_fetch($s);
mysqli_stmt_close($s);

$pages = max(1, (int) ceil($total / $per));
$page  = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$off   = ($page - 1) * $per;

$s = q(
    "SELECT id,username,email,role,status,department,job_title,phone,last_login,created_at
     FROM user_det $wsql ORDER BY $sort $dir, id DESC LIMIT $per OFFSET $off",
    $types,
    ...$params
);
$users = mysqli_fetch_all(mysqli_stmt_get_result($s), MYSQLI_ASSOC);

// Standard members get a read-only directory without phone numbers
if (($_SESSION['role'] ?? '') === 'user') {
    foreach ($users as &$row) { $row['phone'] = ''; }
    unset($row);
}

// Dashboard KPIs
$stats = mysqli_fetch_assoc(mysqli_query(
    $con,
    "SELECT
      COUNT(*) total,
      SUM(status='active') active,
      SUM(status='inactive') inactive,
      SUM(role='admin') admins,
      SUM(role='manager') managers,
      SUM(role='user') members,
      SUM(created_at >= NOW() - INTERVAL 7 DAY) week
     FROM user_det"
));

foreach ($stats as $k => $v) $stats[$k] = (int) $v;

// Distinct departments for filter dropdown & analytics
$depts = mysqli_fetch_all(
    mysqli_query($con, "SELECT department, COUNT(*) cnt FROM user_det GROUP BY department ORDER BY cnt DESC"),
    MYSQLI_ASSOC
);

// 7-day registration trend
$trendRows = mysqli_fetch_all(
    mysqli_query($con, "SELECT DATE(created_at) d, COUNT(*) c FROM user_det WHERE created_at >= CURDATE() - INTERVAL 6 DAY GROUP BY DATE(created_at)"),
    MYSQLI_ASSOC
);
$map = [];
foreach ($trendRows as $tr) $map[$tr['d']] = (int) $tr['c'];
$trend = [];
for ($i = 6; $i >= 0; $i--) {
    $d = date('Y-m-d', strtotime("-$i days"));
    $trend[] = ['date' => date('D', strtotime($d)), 'full' => $d, 'count' => $map[$d] ?? 0];
}

// Recent 5 users for Overview widget
$recent = mysqli_fetch_all(
    mysqli_query($con, "SELECT id,username,email,role,department,created_at FROM user_det ORDER BY created_at DESC LIMIT 5"),
    MYSQLI_ASSOC
);

respond('200', 'Users loaded.', [
    'users'       => $users,
    'total'       => (int) $total,
    'pages'       => $pages,
    'page'        => $page,
    'stats'       => $stats,
    'departments' => $depts,
    'trend'       => $trend,
    'recent'      => $recent,
]);

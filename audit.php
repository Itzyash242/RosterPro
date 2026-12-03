<?php
require 'config.php';
need_role(['admin', 'manager']);

$qstr   = trim($_GET['q'] ?? '');
$action = trim($_GET['action'] ?? '');
$per    = 12;

$where  = [];
$types  = '';
$params = [];

if ($qstr !== '') {
    $where[] = '(actor_name LIKE ? OR target LIKE ? OR details LIKE ? OR ip_address LIKE ?)';
    $like = '%' . $qstr . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
if ($action !== '') {
    $where[] = 'action = ?';
    $types .= 's';
    $params[] = $action;
}

$wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

$s = q("SELECT COUNT(*) FROM audit_logs $wsql", $types, ...$params);
mysqli_stmt_bind_result($s, $total);
mysqli_stmt_fetch($s);
mysqli_stmt_close($s);

$pages = max(1, (int) ceil($total / $per));
$page  = min(max(1, (int) ($_GET['page'] ?? 1)), $pages);
$off   = ($page - 1) * $per;

$s = q("SELECT id,actor_name,action,target,details,ip_address,created_at FROM audit_logs $wsql ORDER BY id DESC LIMIT $per OFFSET $off", $types, ...$params);
$logs = mysqli_fetch_all(mysqli_stmt_get_result($s), MYSQLI_ASSOC);

respond('200', 'Audit logs loaded.', [
    'logs'  => $logs,
    'total' => (int) $total,
    'pages' => $pages,
    'page'  => $page,
]);

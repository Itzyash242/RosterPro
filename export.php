<?php
require 'config.php';
need_role(['admin', 'manager']);

$qstr   = trim($_GET['q'] ?? '');
$role   = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';
$dept   = trim($_GET['department'] ?? '');

$where  = [];
$types  = '';
$params = [];

if ($qstr !== '') {
    $where[] = '(username LIKE ? OR email LIKE ? OR job_title LIKE ? OR department LIKE ?)';
    $like = '%' . $qstr . '%';
    $types .= 'ssss';
    array_push($params, $like, $like, $like, $like);
}
if (in_array($role, ['admin', 'manager', 'user'], true)) { $where[] = 'role = ?'; $types .= 's'; $params[] = $role; }
if (in_array($status, ['active', 'inactive'], true)) { $where[] = 'status = ?'; $types .= 's'; $params[] = $status; }
if ($dept !== '') { $where[] = 'department = ?'; $types .= 's'; $params[] = $dept; }

$wsql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
$s = q("SELECT username,email,role,status,department,job_title,phone,created_at FROM user_det $wsql ORDER BY id DESC", $types, ...$params);

log_audit('CSV_EXPORT', 'user_det', 'Exported filtered user directory to CSV');

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="roster-users-' . date('Y-m-d') . '.csv"');
$out = fopen('php://output', 'w');
fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows non-English names correctly
fputcsv($out, ['Name', 'Email', 'Role', 'Status', 'Department', 'Job Title', 'Phone', 'Joined']);
foreach (mysqli_fetch_all(mysqli_stmt_get_result($s), MYSQLI_ASSOC) as $r) {
    fputcsv($out, array_map(function ($v) {
        $v = (string) $v;
        $isPhone = preg_match('/^\+[\d\s().-]+$/', $v);   // real phone numbers such as +91 98250 11201 stay untouched
        return (!$isPhone && preg_match('/^[=+\-@\t\r]/', $v)) ? "'" . $v : $v;
    }, $r));
}
fclose($out);

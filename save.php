<?php
require 'config.php';
need_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond('405', 'Use POST.', [], 405);

$id     = (int) ($_POST['id'] ?? 0);
$name   = trim($_POST['username'] ?? '');
$email  = strtolower(trim($_POST['email'] ?? ''));
$pw     = $_POST['password'] ?? '';
$role   = in_array($_POST['role'] ?? '', ['admin', 'manager', 'user'], true) ? $_POST['role'] : 'user';
$status = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
$dept   = mb_substr(trim($_POST['department'] ?? 'General') ?: 'General', 0, 60);
$title  = mb_substr(trim($_POST['job_title'] ?? 'Team Member') ?: 'Team Member', 0, 80);
$phone  = mb_substr(trim($_POST['phone'] ?? ''), 0, 30);

if ($name === '' || mb_strlen($name) > 60) respond('005', 'Enter a full name (max 60 characters).', [], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond('006', 'Enter a valid email address.', [], 422);
if (($id === 0 || $pw !== '') && ($pwErr = password_problem($pw)) !== null) respond('007', $pwErr, [], 422);
if ($id === $_SESSION['uid'] && ($role !== 'admin' || $status !== 'active')) {
    respond('008', 'You cannot demote or deactivate your own account.', [], 422);
}

$s = q('SELECT id FROM user_det WHERE email=? AND id<>?', 'si', $email, $id);
mysqli_stmt_store_result($s);
if (mysqli_stmt_num_rows($s)) respond('002', 'This email is already registered.', [], 409);

if ($id) {
    $s = q('SELECT id FROM user_det WHERE id=?', 'i', $id);
    mysqli_stmt_store_result($s);
    if (!mysqli_stmt_num_rows($s)) respond('404', 'User not found.', [], 404);
    mysqli_stmt_close($s);
    q(
        'UPDATE user_det SET username=?,email=?,role=?,status=?,department=?,job_title=?,phone=? WHERE id=?',
        'sssssssi',
        $name, $email, $role, $status, $dept, $title, $phone, $id
    );
    if ($pw !== '') {
        q('UPDATE user_det SET password=? WHERE id=?', 'si', password_hash($pw, PASSWORD_DEFAULT), $id);
    }
    if ($id === $_SESSION['uid']) $_SESSION['name'] = $name;
    log_audit('USER_UPDATED', $email, "Role: $role, Status: $status, Dept: $dept");
    respond('000', 'User updated successfully.');
}

q(
    'INSERT INTO user_det (username,email,password,role,status,department,job_title,phone) VALUES (?,?,?,?,?,?,?,?)',
    'ssssssss',
    $name, $email, password_hash($pw, PASSWORD_DEFAULT), $role, $status, $dept, $title, $phone
);
log_audit('USER_CREATED', $email, "Created as $role in $dept");
respond('000', 'User created successfully.', [], 201);

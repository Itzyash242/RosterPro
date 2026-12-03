<?php
require 'config.php';
need_login();
verify_csrf();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond('405', 'Use POST.', [], 405);

$type = $_POST['type'] ?? 'info';
$uid  = (int) $_SESSION['uid'];
$me   = mysqli_fetch_assoc(mysqli_stmt_get_result(q('SELECT email FROM user_det WHERE id=?', 'i', $uid)));
$isDemo = $me && is_demo_email($me['email']);   // demo accounts keep their email and cannot change password

if ($type === 'password') {
    $cur = $_POST['current_password'] ?? '';
    $new = $_POST['new_password'] ?? '';
    if ($isDemo) respond('403', 'Password changes are disabled for demo accounts.', [], 403);
    if (($pwErr = password_problem($new)) !== null) respond('007', $pwErr, [], 422);

    $u = mysqli_fetch_assoc(mysqli_stmt_get_result(q('SELECT email,password FROM user_det WHERE id=?', 'i', $uid)));
    if (!$u || !check_password($cur, (string) $u['password'])) {
        respond('401', 'Current password is incorrect.', [], 401);
    }
    q('UPDATE user_det SET password=? WHERE id=?', 'si', password_hash($new, PASSWORD_DEFAULT), $uid);
    log_audit('PASSWORD_CHANGED', $u['email'], 'User updated account password');
    respond('000', 'Password updated successfully.');
}

$name  = trim($_POST['username'] ?? '');
$email = strtolower(trim($_POST['email'] ?? ''));
$dept  = mb_substr(trim($_POST['department'] ?? 'General') ?: 'General', 0, 60);
$title = mb_substr(trim($_POST['job_title'] ?? 'Team Member') ?: 'Team Member', 0, 80);
$phone = mb_substr(trim($_POST['phone'] ?? ''), 0, 30);

if ($isDemo) $email = $me['email'];
if ($name === '' || mb_strlen($name) > 60) respond('005', 'Enter a valid name (max 60 characters).', [], 422);
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) respond('006', 'Enter a valid email address.', [], 422);

$s = q('SELECT id FROM user_det WHERE email=? AND id<>?', 'si', $email, $uid);
mysqli_stmt_store_result($s);
if (mysqli_stmt_num_rows($s)) respond('002', 'That email is already in use by another account.', [], 409);

q('UPDATE user_det SET username=?,email=?,department=?,job_title=?,phone=? WHERE id=?', 'sssssi', $name, $email, $dept, $title, $phone, $uid);
$_SESSION['name'] = $name;
log_audit('PROFILE_UPDATED', $email, 'Updated personal profile details');
respond('000', 'Profile saved.');

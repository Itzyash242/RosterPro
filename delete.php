<?php
require 'config.php';
need_admin();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') respond('405', 'Use POST.', [], 405);

$mode = $_POST['mode'] ?? 'single';

if ($mode === 'bulk_delete' || $mode === 'bulk_status') {
    $raw = $_POST['ids'] ?? '';
    $ids = array_values(array_unique(array_filter(array_map('intval', explode(',', $raw)), fn($x) => $x > 0 && $x !== $_SESSION['uid'])));
    if (!$ids) respond('422', 'Select at least one other user.', [], 422);

    $ph = implode(',', array_fill(0, count($ids), '?'));
    $types = str_repeat('i', count($ids));

    if ($mode === 'bulk_delete') {
        $s = q("DELETE FROM user_det WHERE id IN ($ph)", $types, ...$ids);
        $cnt = mysqli_stmt_affected_rows($s);
        log_audit('BULK_DELETE', "$cnt user(s)", 'Removed IDs: ' . implode(', ', $ids));
        respond('200', "$cnt user(s) deleted.");
    }

    $newStatus = ($_POST['status'] ?? '') === 'inactive' ? 'inactive' : 'active';
    $s = q("UPDATE user_det SET status=? WHERE id IN ($ph)", 's' . $types, $newStatus, ...$ids);
    $cnt = mysqli_stmt_affected_rows($s);
    log_audit('BULK_STATUS', "$cnt user(s)", "Set status to $newStatus");
    respond('200', "$cnt user(s) marked as $newStatus.");
}

$id = filter_var($_POST['id'] ?? null, FILTER_VALIDATE_INT);
if (!$id) respond('422', 'A valid user ID is required.', [], 422);
if ($id === $_SESSION['uid']) respond('400', 'You cannot delete your own account.', [], 400);

$info = mysqli_fetch_assoc(mysqli_stmt_get_result(q('SELECT email FROM user_det WHERE id=?', 'i', $id)));
$s = q('DELETE FROM user_det WHERE id=?', 'i', $id);
if (mysqli_stmt_affected_rows($s) > 0) {
    log_audit('USER_DELETED', $info['email'] ?? "ID #$id", 'Permanently removed account');
    respond('200', 'User deleted permanently.');
}
respond('404', 'User not found.', [], 404);

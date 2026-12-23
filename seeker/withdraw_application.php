<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    flash('danger', 'Invalid request.');
    redirect(APP_URL . '/seeker/applications.php');
}

$appId = (int) ($_POST['application_id'] ?? 0);
$res = withdraw_application($seekerId, $appId);
if ($res['success']) {
    flash('success', 'Application withdrawn.');
} else {
    flash('danger', $res['error'] ?? 'Could not withdraw application.');
}
redirect(APP_URL . '/seeker/application_view.php?id=' . $appId);
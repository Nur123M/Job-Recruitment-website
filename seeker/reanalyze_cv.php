<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    flash('danger', 'Invalid request.');
    redirect(APP_URL . '/seeker/upload_cv.php');
}

$activeCv = get_active_cv($seekerId);
if (!$activeCv) {
    flash('warning', 'No active CV to analyze.');
    redirect(APP_URL . '/seeker/upload_cv.php');
}

$result = analyze_cv((int) $activeCv['cv_id']);
if ($result['success']) {
    flash('success', 'CV re-analyzed: ' . (int) $result['skill_count'] . ' skill(s) extracted.');
} else {
    flash('danger', 'Re-analysis failed: ' . ($result['error'] ?? 'unknown error'));
}
redirect(APP_URL . '/seeker/upload_cv.php');
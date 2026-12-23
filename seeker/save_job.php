<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    flash('danger', 'Invalid request.');
    redirect(APP_URL . '/seeker/search_jobs.php');
}

$jobId = (int) ($_POST['job_id'] ?? 0);
$redirectTo = $_POST['redirect'] ?? (APP_URL . '/seeker/search_jobs.php');
// Only allow redirect to our own app
if (!str_starts_with($redirectTo, APP_URL)) {
    $redirectTo = APP_URL . '/seeker/search_jobs.php';
}

if ($jobId > 0) {
    $nowSaved = toggle_saved_job($seekerId, $jobId);
    flash('success', $nowSaved ? 'Job saved.' : 'Job removed from saved.');
}

redirect($redirectTo);
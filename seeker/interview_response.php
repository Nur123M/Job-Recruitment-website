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

$interviewId  = (int) ($_POST['interview_id'] ?? 0);
$applicationId = (int) ($_POST['application_id'] ?? 0);
$response = $_POST['response'] ?? '';

if (!in_array($response, ['accept', 'decline'], true)) {
    flash('danger', 'Invalid response.');
    redirect(APP_URL . '/seeker/application_view.php?id=' . $applicationId);
}

// Ownership check: the interview's application must belong to this seeker
$stmt = db()->prepare("
    SELECT iv.*, a.seeker_id, j.job_title, j.company_id
    FROM interviews iv
    JOIN applications a ON a.application_id = iv.application_id
    JOIN jobs j ON j.job_id = a.job_id
    WHERE iv.interview_id = :iv AND a.seeker_id = :s
    LIMIT 1
");
$stmt->execute([':iv' => $interviewId, ':s' => $seekerId]);
$iv = $stmt->fetch();

if (!$iv) {
    flash('danger', 'Interview not found.');
    redirect(APP_URL . '/seeker/applications.php');
}

if ($iv['interview_status'] !== 'proposed') {
    flash('warning', 'This interview has already been responded to.');
    redirect(APP_URL . '/seeker/application_view.php?id=' . $applicationId);
}

try {
    $pdo = db();
    $pdo->beginTransaction();

    $newStatus = $response === 'accept' ? 'accepted' : 'declined';
    $pdo->prepare("UPDATE interviews SET interview_status = :s WHERE interview_id = :iv")
        ->execute([':s' => $newStatus, ':iv' => $interviewId]);

    // Notify company user
    $stmt = $pdo->prepare("SELECT user_id FROM companies WHERE company_id = :c LIMIT 1");
    $stmt->execute([':c' => (int) $iv['company_id']]);
    $companyUserId = (int) $stmt->fetchColumn();
    if ($companyUserId) {
        notify_user($companyUserId,
            'Interview ' . $newStatus,
            'Candidate ' . $newStatus . ' the interview for ' . $iv['job_title'],
            '/company/application_view.php?id=' . $applicationId,
            'interview');
    }

    $pdo->commit();
    flash('success', $response === 'accept' ? 'Interview accepted.' : 'Interview declined.');
} catch (Throwable $e) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    error_log('interview_response failed: ' . $e->getMessage());
    flash('danger', 'Could not save your response. Please try again.');
}

redirect(APP_URL . '/seeker/application_view.php?id=' . $applicationId);
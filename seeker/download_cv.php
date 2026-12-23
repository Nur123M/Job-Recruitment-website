<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);

$cvId = (int) ($_GET['id'] ?? 0);
if ($cvId <= 0) {
    http_response_code(400);
    exit('Bad request');
}

// Owner-only check
$stmt = db()->prepare("SELECT * FROM cvs WHERE cv_id = :cv AND seeker_id = :s LIMIT 1");
$stmt->execute([':cv' => $cvId, ':s' => $seekerId]);
$cv = $stmt->fetch();

if (!$cv) {
    http_response_code(404);
    exit('CV not found');
}

$path = CV_UPLOAD_PATH . DIRECTORY_SEPARATOR . $cv['cv_stored_name'];
if (!is_file($path)) {
    http_response_code(404);
    exit('File missing on server');
}

// Determine content type
$mime = $cv['cv_file_type'] === 'pdf'
    ? 'application/pdf'
    : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . rawurlencode($cv['cv_file_name']) . '"');
header('Content-Length: ' . filesize($path));
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');

readfile($path);
exit;
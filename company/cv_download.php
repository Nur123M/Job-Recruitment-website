<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) { http_response_code(403); exit('Forbidden'); }
$companyId = (int) $company['company_id'];

$cvId = (int) ($_GET['id'] ?? 0);
if ($cvId <= 0) { http_response_code(400); exit('Bad request'); }

// The company may download a CV only if the owning seeker has an application
// to one of this company's jobs.
$stmt = db()->prepare("
    SELECT c.*
    FROM cvs c
    WHERE c.cv_id = :cv
      AND EXISTS (
          SELECT 1 FROM applications a
          JOIN jobs j ON j.job_id = a.job_id
          WHERE a.seeker_id = c.seeker_id AND j.company_id = :c
      )
    LIMIT 1
");
$stmt->execute([':cv' => $cvId, ':c' => $companyId]);
$cv = $stmt->fetch();

if (!$cv) { http_response_code(403); exit('Forbidden: this CV is not from one of your applicants.'); }

$path = CV_UPLOAD_PATH . DIRECTORY_SEPARATOR . $cv['cv_stored_name'];
if (!is_file($path)) { http_response_code(404); exit('File missing'); }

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
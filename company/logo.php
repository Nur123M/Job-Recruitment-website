<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';

$companyId = (int) ($_GET['id'] ?? 0);
if ($companyId <= 0) { http_response_code(400); exit; }

$company = get_company_by_id($companyId);
if (!$company || empty($company['company_logo'])) {
    http_response_code(404); exit;
}

$path = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . $company['company_logo'];
if (!is_file($path)) { http_response_code(404); exit; }

$mime = mime_content_type($path) ?: 'application/octet-stream';
header('Content-Type: ' . $mime);
header('Content-Length: ' . filesize($path));
header('Cache-Control: public, max-age=86400');
header('X-Content-Type-Options: nosniff');
readfile($path);
exit;
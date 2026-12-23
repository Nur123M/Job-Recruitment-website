<?php
require_once __DIR__ . '/../config/database.php';

/**
 * Escape output (XSS protection).
 */
function e(?string $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Redirect helper.
 */
function redirect(string $url): void
{
    header('Location: ' . $url);
    exit;
}

/**
 * Get a single setting from system_settings (cached per request).
 */
function setting(string $key, $default = null)
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            $rows = db()->query('SELECT setting_key, setting_value FROM system_settings')->fetchAll();
            foreach ($rows as $r) {
                $cache[$r['setting_key']] = $r['setting_value'];
            }
        } catch (Throwable $e) {
            // table might not exist yet during bootstrap
        }
    }
    return $cache[$key] ?? $default;
}

/**
 * Start session safely. Call this once at the top of any page needing a session.
 */
function app_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * CSRF token generation (one per session).
 */
function csrf_token(): string
{
    app_session_start();
    if (empty($_SESSION['csrf_token']) ||
        ($_SESSION['csrf_token_time'] ?? 0) < time() - CSRF_TOKEN_LIFETIME) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        $_SESSION['csrf_token_time'] = time();
    }
    return $_SESSION['csrf_token'];
}

/**
 * CSRF check for POST requests.
 */
function csrf_verify(?string $token): bool
{
    app_session_start();
    if (empty($_SESSION['csrf_token'])) {
        return false;
    }
    return is_string($token) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Generate a UUID v4 string (for filenames, etc.).
 */
function uuid_v4(): string
{
    $data = random_bytes(16);
    $data[6] = chr((ord($data[6]) & 0x0f) | 0x40);
    $data[8] = chr((ord($data[8]) & 0x3f) | 0x80);
    return vsprintf('%s%s-%s-%s-%s-%s%s%s', str_split(bin2hex($data), 4));
}

/**
 * Format money.
 */
function money(?float $amount, string $currency = 'KES'): string
{
    if ($amount === null) {
        return '—';
    }
    return $currency . ' ' . number_format($amount, 0);
}

/**
 * Human-readable time ago.
 */
function time_ago(string $datetime): string
{
    $ts = strtotime($datetime);
    if (!$ts) {
        return '';
    }
    $diff = time() - $ts;
    if ($diff < 60)         return 'just now';
    if ($diff < 3600)       return floor($diff / 60) . 'm ago';
    if ($diff < 86400)      return floor($diff / 3600) . 'h ago';
    if ($diff < 30 * 86400) return floor($diff / 86400) . 'd ago';
    return date('M j, Y', $ts);
}

/* ============================================================
   Phase 2 additions — validation, flash, old input
   ============================================================ */

/**
 * Trim + normalise a string. Returns '' for null.
 */
function clean(?string $v): string
{
    return trim((string) $v);
}

/**
 * Validate an email address.
 */
function is_valid_email(string $email): bool
{
    return filter_var($email, FILTER_VALIDATE_EMAIL) !== false;
}

/**
 * Validate a phone number (Kenyan / international-ish, 9–15 digits, optional + and spaces).
 */
function is_valid_phone(string $phone): bool
{
    $digits = preg_replace('/\D+/', '', $phone);
    return strlen($digits) >= 9 && strlen($digits) <= 15;
}

/**
 * Password strength: min 8 chars, at least one letter and one number.
 * Returns error string or null when valid.
 */
function validate_password(string $password): ?string
{
    if (strlen($password) < 8) {
        return 'Password must be at least 8 characters long.';
    }
    if (!preg_match('/[A-Za-z]/', $password) || !preg_match('/\d/', $password)) {
        return 'Password must contain at least one letter and one number.';
    }
    return null;
}

/**
 * Set a flash message. Types: success | danger | warning | info
 */
function flash(string $type, string $message): void
{
    app_session_start();
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * Get and clear flash messages.
 */
function get_flashes(): array
{
    app_session_start();
    $all = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $all;
}

/**
 * Remember submitted form values so they can be re-filled after a validation error.
 */
function set_old(array $data): void
{
    app_session_start();
    $_SESSION['old_input'] = $data;
}

/**
 * Fetch an old input value.
 */
function old(string $key, $default = ''): string
{
    app_session_start();
    if (!isset($_SESSION['old_input'])) {
        return (string) $default;
    }
    $val = $_SESSION['old_input'][$key] ?? $default;
    return (string) $val;
}

/**
 * Clear old input (call after rendering a form successfully).
 */
function clear_old(): void
{
    app_session_start();
    unset($_SESSION['old_input']);
}

/**
 * Redirect with a flash message.
 */
function redirect_with_flash(string $url, string $type, string $message): void
{
    flash($type, $message);
    redirect($url);
}

/**
 * Simple rate limiter using session (per browser). Returns true if allowed.
 */
function rate_limit(string $key, int $maxAttempts, int $windowSeconds): bool
{
    app_session_start();
    $now = time();
    $bucket = $_SESSION['rate_' . $key] ?? ['count' => 0, 'reset' => $now + $windowSeconds];
    if ($now > $bucket['reset']) {
        $bucket = ['count' => 0, 'reset' => $now + $windowSeconds];
    }
    $bucket['count']++;
    $_SESSION['rate_' . $key] = $bucket;
    return $bucket['count'] <= $maxAttempts;
}

/**
 * Get client IP (for logging).
 */
function client_ip(): string
{
    return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
}

/* ============================================================
   Phase 3 additions — seeker helpers
   ============================================================ */

/**
 * Get the seeker profile row for a user id. Returns null if none.
 */
function get_seeker_by_user(int $userId): ?array
{
    $stmt = db()->prepare("SELECT * FROM job_seekers WHERE user_id = :u LIMIT 1");
    $stmt->execute([':u' => $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Get the seeker_id for a user id (self-heals if missing).
 */
function resolve_seeker_id(int $userId): int
{
    $row = get_seeker_by_user($userId);
    if (!$row) {
        db()->prepare("INSERT INTO job_seekers (user_id) VALUES (:u)")
            ->execute([':u' => $userId]);
        return (int) db()->lastInsertId();
    }
    return (int) $row['seeker_id'];
}

/**
 * Get the currently active CV for a seeker (or null).
 */
function get_active_cv(int $seekerId): ?array
{
    $stmt = db()->prepare("
        SELECT c.*, cet.extraction_status
        FROM cvs c
        LEFT JOIN cv_extracted_text cet ON cet.cv_id = c.cv_id
        WHERE c.seeker_id = :s AND c.is_active = 1
        ORDER BY c.uploaded_at DESC
        LIMIT 1
    ");
    $stmt->execute([':s' => $seekerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Calculate profile completion percentage (0-100) and a per-section breakdown.
 */
function profile_completion(array $user, array $seeker, ?array $activeCv = null): array
{
    $sections = [
        'basic' => [
            'label'    => 'Basic information',
            'weight'   => 20,
            'checks'   => [
                'Full name'      => !empty($user['user_name']),
                'Email'          => !empty($user['user_email']),
                'Phone'          => !empty($user['user_phone']),
                'Location'       => !empty($user['user_location']),
            ],
        ],
        'headline' => [
            'label'    => 'Professional headline & bio',
            'weight'   => 15,
            'checks'   => [
                'Headline' => !empty($seeker['seeker_headline']),
                'Bio'      => !empty($seeker['seeker_bio']) && strlen($seeker['seeker_bio']) >= 30,
            ],
        ],
        'education' => [
            'label'    => 'Education & experience',
            'weight'   => 20,
            'checks'   => [
                'Education level set' => !empty($seeker['education_level']) && $seeker['education_level'] !== 'none',
                'Years of experience' => isset($seeker['years_experience']) && $seeker['years_experience'] !== null,
            ],
        ],
        'links' => [
            'label'    => 'Online presence',
            'weight'   => 10,
            'checks'   => [
                'LinkedIn URL'  => !empty($seeker['linkedin_url']),
                'Portfolio URL' => !empty($seeker['portfolio_url']),
            ],
        ],
        'cv' => [
            'label'    => 'CV uploaded',
            'weight'   => 35,
            'checks'   => [
                'Active CV' => $activeCv !== null,
            ],
        ],
    ];

    $score = 0;
    $breakdown = [];

    foreach ($sections as $key => $sec) {
        $total = count($sec['checks']);
        $done  = 0;
        foreach ($sec['checks'] as $label => $ok) {
            if ($ok) $done++;
        }
        $ratio = $total > 0 ? $done / $total : 0;
        $points = $ratio * $sec['weight'];
        $score += $points;

        $breakdown[$key] = [
            'label'   => $sec['label'],
            'weight'  => $sec['weight'],
            'earned'  => round($points, 1),
            'done'    => $done,
            'total'   => $total,
            'checks'  => $sec['checks'],
        ];
    }

    return [
        'percentage' => (int) round($score),
        'breakdown'  => $breakdown,
    ];
}

/**
 * Persist the profile completion percentage on job_seekers.profile_complete.
 */
function save_profile_completion(int $seekerId, int $percentage): void
{
    try {
        db()->prepare("UPDATE job_seekers SET profile_complete = :p WHERE seeker_id = :s")
            ->execute([':p' => $percentage, ':s' => $seekerId]);
    } catch (Throwable $e) { /* ignore */ }
}

/**
 * Safe display of profile picture initials.
 */
function initials(string $name): string
{
    $parts = preg_split('/\s+/', trim($name));
    $out = '';
    foreach ($parts as $p) {
        if ($p !== '') $out .= strtoupper($p[0]);
        if (strlen($out) >= 2) break;
    }
    return $out ?: '?';
}

/* ============================================================
   Phase 4 additions — company helpers + shared status helpers
   ============================================================ */

/**
 * Get the company row for a user id (null if none).
 */
function get_company_by_user(int $userId): ?array
{
    $stmt = db()->prepare("SELECT * FROM companies WHERE user_id = :u LIMIT 1");
    $stmt->execute([':u' => $userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Get company by company_id.
 */
function get_company_by_id(int $companyId): ?array
{
    $stmt = db()->prepare("SELECT * FROM companies WHERE company_id = :c LIMIT 1");
    $stmt->execute([':c' => $companyId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * URL to a company logo through the public proxy (null if none).
 */
function company_logo_url(?array $company): ?string
{
    if ($company && !empty($company['company_logo'])) {
        return APP_URL . '/company/logo.php?id=' . (int) $company['company_id'];
    }
    return null;
}

/**
 * Human-readable application status.
 */
function status_label(string $s): string
{
    return [
        'submitted'           => 'Submitted',
        'under_review'        => 'Under review',
        'shortlisted'         => 'Shortlisted',
        'interview_scheduled' => 'Interview scheduled',
        'successful'          => 'Successful',
        'unsuccessful'        => 'Unsuccessful',
        'withdrawn'           => 'Withdrawn',
    ][$s] ?? ucfirst(str_replace('_', ' ', $s));
}

/**
 * Badge color class for an application status.
 */
function status_color(string $s): string
{
    return [
        'submitted'           => 'info',
        'under_review'        => 'warning',
        'shortlisted'         => 'accent',
        'interview_scheduled' => 'accent',
        'successful'          => 'success',
        'unsuccessful'        => 'danger',
        'withdrawn'           => 'soft',
    ][$s] ?? 'soft';
}

/**
 * All valid application statuses for a select dropdown.
 */
function application_statuses(): array
{
    return [
        'submitted'           => 'Submitted',
        'under_review'        => 'Under review',
        'shortlisted'         => 'Shortlisted',
        'interview_scheduled' => 'Interview scheduled',
        'successful'          => 'Successful',
        'unsuccessful'        => 'Unsuccessful',
    ];
}

/**
 * Notify a user (insert into notifications table). Best-effort.
 */
function notify_user(int $userId, string $title, string $body = '', string $link = '', string $type = 'general'): void
{
    try {
        db()->prepare("
            INSERT INTO notifications (user_id, notification_title, notification_body, notification_link, notification_type)
            VALUES (:u, :t, :b, :l, :ty)
        ")->execute([
            ':u'  => $userId,
            ':t'  => $title,
            ':b'  => $body,
            ':l'  => $link,
            ':ty' => $type,
        ]);
    } catch (Throwable $e) {
        error_log('notify_user failed: ' . $e->getMessage());
    }
}

/**
 * Check that a job belongs to the given company. Returns the job row or null.
 */
function job_belongs_to_company(int $jobId, int $companyId): ?array
{
    $stmt = db()->prepare("SELECT * FROM jobs WHERE job_id = :j AND company_id = :c LIMIT 1");
    $stmt->execute([':j' => $jobId, ':c' => $companyId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Check that an application belongs to a job owned by the given company.
 */
function application_for_company(int $applicationId, int $companyId): ?array
{
    $stmt = db()->prepare("
        SELECT a.*, j.job_title, j.company_id, j.job_location,
               js.seeker_id, js.seeker_headline, js.education_level, js.years_experience,
               u.user_id AS seeker_user_id, u.user_name AS seeker_name,
               u.user_email AS seeker_email, u.user_phone AS seeker_phone,
               u.user_location AS seeker_location
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN job_seekers js ON js.seeker_id = a.seeker_id
        JOIN users u ON u.user_id = js.user_id
        WHERE a.application_id = :a AND j.company_id = :c
        LIMIT 1
    ");
    $stmt->execute([':a' => $applicationId, ':c' => $companyId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Safe directory ensure helper.
 */
function ensure_dir(string $path): bool
{
    if (!is_dir($path)) {
        @mkdir($path, 0775, true);
    }
    return is_dir($path) && is_writable($path);
}

/* ============================================================
   Phase 5 additions — CV analysis helpers
   ============================================================ */

/**
 * Run the CV analyzer on a cv_id. Returns the analyzer result array.
 */
function analyze_cv(int $cvId): array
{
    require_once __DIR__ . '/cv/CvAnalyzer.php';
    try {
        return (new CvAnalyzer())->analyze($cvId);
    } catch (Throwable $e) {
        error_log('analyze_cv fatal: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Analysis failed'];
    }
}

/**
 * Get the extraction row + joined skill names for a cv_id.
 */
function get_cv_analysis(int $cvId): array
{
    $pdo = db();

    $stmt = $pdo->prepare("SELECT * FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
    $stmt->execute([':cv' => $cvId]);
    $extraction = $stmt->fetch() ?: null;

    $stmt = $pdo->prepare("
        SELECT s.skill_id, s.skill_name, s.skill_category, cs.confidence
        FROM cv_skills cs
        JOIN skills s ON s.skill_id = cs.skill_id
        WHERE cs.cv_id = :cv
        ORDER BY cs.confidence DESC, s.skill_name ASC
    ");
    $stmt->execute([':cv' => $cvId]);
    $skills = $stmt->fetchAll();

    return ['extraction' => $extraction, 'skills' => $skills];
}

/**
 * Human summary line for an extraction status.
 */
function extraction_status_label(?string $status): string
{
    return [
        'pending' => 'Pending',
        'success' => 'Analyzed',
        'failed'  => 'Failed',
    ][$status ?? 'pending'] ?? 'Pending';
}

function extraction_status_color(?string $status): string
{
    return [
        'pending' => 'warning',
        'success' => 'success',
        'failed'  => 'danger',
    ][$status ?? 'pending'] ?? 'warning';
}

/* ============================================================
   Phase 6 additions — recommendations, apply, save
   ============================================================ */

/**
 * Generate (or refresh) recommendations for a seeker.
 */
function generate_recommendations(int $seekerId, int $limit = 50): int
{
    $pdo = db();

    $cv = get_active_cv($seekerId);
    if (!$cv) return 0;

    // Extraction must be success; otherwise matching is meaningless
    $stmt = $pdo->prepare("SELECT extraction_status FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
    $stmt->execute([':cv' => (int) $cv['cv_id']]);
    $status = $stmt->fetchColumn();
    if ($status !== 'success') return 0;

    // Fetch candidate jobs (open, non-expired, not applied, not withdrawn)
    $stmt = $pdo->prepare("
        SELECT j.job_id
        FROM jobs j
        WHERE j.job_status = 'open'
          AND (j.application_deadline IS NULL OR j.application_deadline >= CURDATE())
          AND NOT EXISTS (
              SELECT 1 FROM applications a
              WHERE a.job_id = j.job_id AND a.seeker_id = :s
                AND a.status <> 'withdrawn'
          )
        ORDER BY j.created_at DESC
        LIMIT 500
    ");
    $stmt->execute([':s' => $seekerId]);
    $jobIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($jobIds)) {
        $pdo->prepare("DELETE FROM job_recommendations WHERE seeker_id = :s")->execute([':s' => $seekerId]);
        return 0;
    }

    require_once __DIR__ . '/matching/MatchEngine.php';
    $engine = new MatchEngine($pdo);

    $scored = [];
    foreach ($jobIds as $jid) {
        $r = $engine->score($seekerId, (int) $jid);
        $scored[] = [
            'job_id'      => (int) $jid,
            'match_score' => (float) $r['score'],
            'breakdown'   => $r['breakdown'],
        ];
    }

    // Sort by score desc, take top N
    usort($scored, fn($a, $b) => $b['match_score'] <=> $a['match_score']);
    $scored = array_slice($scored, 0, $limit);

    try {
        $pdo->beginTransaction();
        $pdo->prepare("DELETE FROM job_recommendations WHERE seeker_id = :s")->execute([':s' => $seekerId]);
        $ins = $pdo->prepare("
            INSERT INTO job_recommendations (seeker_id, job_id, match_score, score_breakdown, generated_at)
            VALUES (:s, :j, :m, :b, NOW())
        ");
        foreach ($scored as $row) {
            $ins->execute([
                ':s' => $seekerId,
                ':j' => $row['job_id'],
                ':m' => $row['match_score'],
                ':b' => json_encode($row['breakdown']),
            ]);
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('generate_recommendations failed: ' . $e->getMessage());
        return 0;
    }

    return count($scored);
}

/**
 * Refresh recommendations for all seekers who might be affected by a newly-posted/edited job.
 */
function refresh_recommendations_for_job(int $jobId): void
{
    try {
        $stmt = db()->query("
            SELECT DISTINCT c.seeker_id
            FROM cvs c
            JOIN cv_extracted_text cet ON cet.cv_id = c.cv_id
            WHERE c.is_active = 1 AND cet.extraction_status = 'success'
            LIMIT 200
        ");
        foreach ($stmt->fetchAll(PDO::FETCH_COLUMN) as $sid) {
            generate_recommendations((int) $sid, 50);
        }
    } catch (Throwable $e) {
        error_log('refresh_recommendations_for_job failed: ' . $e->getMessage());
    }
}

/**
 * Has the seeker already applied to this job (excluding withdrawn)?
 */
function seeker_has_applied(int $seekerId, int $jobId): bool
{
    $stmt = db()->prepare("
        SELECT 1 FROM applications
        WHERE seeker_id = :s AND job_id = :j AND status <> 'withdrawn'
        LIMIT 1
    ");
    $stmt->execute([':s' => $seekerId, ':j' => $jobId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Is a job saved by the seeker?
 */
function seeker_saved_job(int $seekerId, int $jobId): bool
{
    $stmt = db()->prepare("SELECT 1 FROM saved_jobs WHERE seeker_id = :s AND job_id = :j LIMIT 1");
    $stmt->execute([':s' => $seekerId, ':j' => $jobId]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Toggle a saved job. Returns true if now saved, false if removed.
 */
function toggle_saved_job(int $seekerId, int $jobId): bool
{
    if (seeker_saved_job($seekerId, $jobId)) {
        db()->prepare("DELETE FROM saved_jobs WHERE seeker_id = :s AND job_id = :j")
            ->execute([':s' => $seekerId, ':j' => $jobId]);
        return false;
    }
    db()->prepare("INSERT INTO saved_jobs (seeker_id, job_id) VALUES (:s, :j)")
        ->execute([':s' => $seekerId, ':j' => $jobId]);
    return true;
}

/**
 * Create an application. Returns ['success'=>bool, 'application_id'=>?int, 'error'=>?string].
 */
function apply_to_job(int $seekerId, int $jobId, ?int $cvId, string $coverLetter): array
{
    $pdo = db();

    // Job must exist and be open, non-expired
    $stmt = $pdo->prepare("
        SELECT * FROM jobs
        WHERE job_id = :j AND job_status = 'open'
          AND (application_deadline IS NULL OR application_deadline >= CURDATE())
        LIMIT 1
    ");
    $stmt->execute([':j' => $jobId]);
    $job = $stmt->fetch();
    if (!$job) return ['success' => false, 'application_id' => null, 'error' => 'This vacancy is no longer accepting applications.'];

    // Already applied?
    if (seeker_has_applied($seekerId, $jobId)) {
        return ['success' => false, 'application_id' => null, 'error' => 'You have already applied to this job.'];
    }

    try {
        $pdo->beginTransaction();

        $pdo->prepare("
            INSERT INTO applications (job_id, seeker_id, cv_id, cover_letter, status)
            VALUES (:j, :s, :cv, :cl, 'submitted')
        ")->execute([
            ':j'  => $jobId,
            ':s'  => $seekerId,
            ':cv' => $cvId,
            ':cl' => $coverLetter !== '' ? $coverLetter : null,
        ]);
        $appId = (int) $pdo->lastInsertId();

        // Notify company user
        $stmt = $pdo->prepare("SELECT user_id FROM companies WHERE company_id = :c LIMIT 1");
        $stmt->execute([':c' => (int) $job['company_id']]);
        $companyUserId = (int) $stmt->fetchColumn();
        if ($companyUserId) {
            notify_user($companyUserId, 'New application received',
                'Someone applied to ' . $job['job_title'],
                '/company/application_view.php?id=' . $appId, 'application');
        }

        // Remove this job from recommendations (already applied)
        $pdo->prepare("DELETE FROM job_recommendations WHERE seeker_id = :s AND job_id = :j")
            ->execute([':s' => $seekerId, ':j' => $jobId]);

        $pdo->commit();
        return ['success' => true, 'application_id' => $appId, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('apply_to_job failed: ' . $e->getMessage());
        return ['success' => false, 'application_id' => null, 'error' => 'Could not submit your application. Please try again.'];
    }
}

/* ============================================================
   Phase 7 additions — seeker application helpers
   ============================================================ */

/**
 * Load one application belonging to a seeker (ownership-scoped).
 * Returns the application joined with job + company + category info, or null.
 */
function get_seeker_application(int $seekerId, int $applicationId): ?array
{
    $stmt = db()->prepare("
        SELECT a.*, j.job_title, j.job_location, j.employment_type, j.experience_level,
               j.job_status, j.application_deadline, j.company_id,
               c.company_name, c.company_logo, c.verification_status, c.company_industry,
               cat.category_name
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN companies c ON c.company_id = j.company_id
        LEFT JOIN job_categories cat ON cat.category_id = j.category_id
        WHERE a.application_id = :a AND a.seeker_id = :s
        LIMIT 1
    ");
    $stmt->execute([':a' => $applicationId, ':s' => $seekerId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Can the seeker still withdraw this application?
 * Rules: status must not already be withdrawn/successful/unsuccessful.
 */
function seeker_can_withdraw(array $application): bool
{
    $locked = ['withdrawn', 'successful', 'unsuccessful'];
    return !in_array($application['status'] ?? '', $locked, true);
}

/**
 * Withdraw an application. Sets status = 'withdrawn', notifies the company.
 * Returns ['success'=>bool, 'error'=>?string].
 */
function withdraw_application(int $seekerId, int $applicationId): array
{
    $app = get_seeker_application($seekerId, $applicationId);
    if (!$app) {
        return ['success' => false, 'error' => 'Application not found.'];
    }
    if (!seeker_can_withdraw($app)) {
        return ['success' => false, 'error' => 'This application can no longer be withdrawn.'];
    }

    try {
        $pdo = db();
        $pdo->beginTransaction();

        $pdo->prepare("UPDATE applications SET status = 'withdrawn' WHERE application_id = :a")
            ->execute([':a' => $applicationId]);

        // Notify company user
        $stmt = $pdo->prepare("SELECT user_id FROM companies WHERE company_id = :c LIMIT 1");
        $stmt->execute([':c' => (int) $app['company_id']]);
        $companyUserId = (int) $stmt->fetchColumn();
        if ($companyUserId) {
            $stmt2 = $pdo->prepare("
                SELECT u.user_name
                FROM job_seekers js
                JOIN users u ON u.user_id = js.user_id
                WHERE js.seeker_id = :s LIMIT 1
            ");
            $stmt2->execute([':s' => $seekerId]);
            $seekerName = $stmt2->fetchColumn() ?: 'A candidate';
            notify_user($companyUserId, 'Application withdrawn',
                $seekerName . ' withdrew their application for ' . $app['job_title'],
                '/company/application_view.php?id=' . $applicationId, 'application');
        }

        $pdo->commit();
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) $pdo->rollBack();
        error_log('withdraw_application failed: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Could not withdraw your application. Please try again.'];
    }
}

/**
 * Build a chronological timeline of an application's events.
 * Synthesized from applied_at, interviews, feedback, and current status.
 */
function application_timeline(array $application): array
{
    $events = [];

    $events[] = [
        'when'   => $application['applied_at'],
        'label'  => 'Application submitted',
        'detail' => 'Your application was received by the employer.',
        'type'   => 'submitted',
    ];

    // Interviews
    $stmt = db()->prepare("SELECT * FROM interviews WHERE application_id = :a ORDER BY interview_date ASC");
    $stmt->execute([':a' => (int) $application['application_id']]);
    foreach ($stmt->fetchAll() as $iv) {
        $events[] = [
            'when'   => $iv['created_at'] ?? $iv['interview_date'],
            'label'  => 'Interview ' . $iv['interview_status'],
            'detail' => date('M j, Y H:i', strtotime($iv['interview_date']))
                        . ' · ' . str_replace('_', ' ', $iv['interview_mode'])
                        . ($iv['interview_location'] ? ' · ' . $iv['interview_location'] : ''),
            'type'   => 'interview',
        ];
    }

    // Feedback
    $stmt = db()->prepare("SELECT * FROM application_feedback WHERE application_id = :a ORDER BY created_at ASC");
    $stmt->execute([':a' => (int) $application['application_id']]);
    foreach ($stmt->fetchAll() as $fb) {
        $events[] = [
            'when'   => $fb['created_at'],
            'label'  => 'Feedback from employer',
            'detail' => $fb['feedback_text'],
            'type'   => 'feedback',
        ];
    }

    // Current status marker (if different from submitted)
    if (($application['status'] ?? 'submitted') !== 'submitted') {
        $events[] = [
            'when'   => $application['updated_at'],
            'label'  => 'Status: ' . status_label($application['status']),
            'detail' => 'The employer updated your application status.',
            'type'   => 'status',
        ];
    }

    usort($events, fn($a, $b) => strtotime($a['when']) <=> strtotime($b['when']));
    return $events;
}

/**
 * Interviews for an application (seeker view).
 */
function get_interviews_for_application(int $applicationId): array
{
    $stmt = db()->prepare("SELECT * FROM interviews WHERE application_id = :a ORDER BY interview_date DESC");
    $stmt->execute([':a' => $applicationId]);
    return $stmt->fetchAll();
}

/**
 * Feedback for an application (seeker view).
 */
function get_feedback_for_application(int $applicationId): array
{
    $stmt = db()->prepare("
        SELECT f.*, c.company_name
        FROM application_feedback f
        JOIN companies c ON c.company_id = f.company_id
        WHERE f.application_id = :a
        ORDER BY f.created_at DESC
    ");
    $stmt->execute([':a' => $applicationId]);
    return $stmt->fetchAll();
}

/* ============================================================
   Phase 8 additions — company analytics, bulk actions, comparison
   ============================================================ */

/**
 * Company recruitment analytics for the dashboard.
 */
function company_analytics(int $companyId): array
{
    $pdo = db();
    $out = [
        'avg_apps_per_job'      => 0.0,
        'response_rate'         => 0.0,
        'time_to_first_app_days' => null,
        'top_skills'            => [],
        'median_time_to_hire'   => null,
    ];

    // total jobs + total applications
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM jobs WHERE company_id = :c");
    $stmt->execute([':c' => $companyId]);
    $totalJobs = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        WHERE j.company_id = :c
    ");
    $stmt->execute([':c' => $companyId]);
    $totalApps = (int) $stmt->fetchColumn();

    if ($totalJobs > 0) {
        $out['avg_apps_per_job'] = round($totalApps / $totalJobs, 2);
    }

    // response rate = applications where status <> 'submitted' / total
    if ($totalApps > 0) {
        $stmt = $pdo->prepare("
            SELECT COUNT(*) FROM applications a
            JOIN jobs j ON j.job_id = a.job_id
            WHERE j.company_id = :c AND a.status <> 'submitted'
        ");
        $stmt->execute([':c' => $companyId]);
        $actioned = (int) $stmt->fetchColumn();
        $out['response_rate'] = round($actioned / $totalApps, 3);
    }

    // time to first application: for each job, DATEDIFF(first_app_applied_at, job.created_at) avg
    $stmt = $pdo->prepare("
        SELECT AVG(DATEDIFF(first_app.applied_at, j.created_at)) AS avg_days
        FROM jobs j
        JOIN (
            SELECT a.job_id, MIN(a.applied_at) AS applied_at
            FROM applications a
            GROUP BY a.job_id
        ) AS first_app ON first_app.job_id = j.job_id
        WHERE j.company_id = :c
    ");
    $stmt->execute([':c' => $companyId]);
    $row = $stmt->fetch();
    if ($row && $row['avg_days'] !== null) {
        $out['time_to_first_app_days'] = round((float) $row['avg_days'], 1);
    }

    // top skills in applicants (skills from their active CVs)
    $stmt = $pdo->prepare("
        SELECT s.skill_name, COUNT(DISTINCT cs.cv_id) AS cnt
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN cvs c ON c.seeker_id = a.seeker_id AND c.is_active = 1
        JOIN cv_skills cs ON cs.cv_id = c.cv_id
        JOIN skills s ON s.skill_id = cs.skill_id
        WHERE j.company_id = :c
        GROUP BY s.skill_id
        ORDER BY cnt DESC, s.skill_name ASC
        LIMIT 10
    ");
    $stmt->execute([':c' => $companyId]);
    $out['top_skills'] = $stmt->fetchAll();

    // median time to hire: applications with status='successful' and updated_at > applied_at
    $stmt = $pdo->prepare("
        SELECT DATEDIFF(a.updated_at, a.applied_at) AS days
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        WHERE j.company_id = :c AND a.status = 'successful'
        ORDER BY days ASC
    ");
    $stmt->execute([':c' => $companyId]);
    $days = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    if ($days) {
        $n = count($days);
        $mid = intdiv($n, 2);
        $out['median_time_to_hire'] = $n % 2 ? $days[$mid] : round(($days[$mid - 1] + $days[$mid]) / 2, 1);
    }

    return $out;
}

/**
 * Bulk-update application statuses for a company.
 *
 * @param array<int> $applicationIds
 */
function bulk_update_application_status(int $companyId, array $applicationIds, string $newStatus): int
{
    if (empty($applicationIds)) return 0;
    if (!array_key_exists($newStatus, application_statuses())) return 0;

    // Filter to IDs that belong to this company
    $placeholders = implode(',', array_fill(0, count($applicationIds), '?'));
    $stmt = db()->prepare("
        SELECT a.application_id, a.status, a.seeker_id, j.job_title, j.company_id,
               js.user_id AS seeker_user_id
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        JOIN job_seekers js ON js.seeker_id = a.seeker_id
        WHERE a.application_id IN ($placeholders) AND j.company_id = ?
    ");
    $stmt->execute(array_merge($applicationIds, [$companyId]));
    $valid = $stmt->fetchAll();

    if (!$valid) return 0;

    $pdo = db();
    $updated = 0;

    try {
        $pdo->beginTransaction();
        $upd = $pdo->prepare("UPDATE applications SET status = :s WHERE application_id = :a");
        foreach ($valid as $row) {
            if ($row['status'] === $newStatus) continue;
            $upd->execute([':s' => $newStatus, ':a' => (int) $row['application_id']]);
            $updated++;

            notify_user(
                (int) $row['seeker_user_id'],
                'Application status updated',
                'Your application for ' . $row['job_title'] . ' is now: ' . status_label($newStatus),
                '/seeker/applications.php',
                'application'
            );
        }
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('bulk_update_application_status failed: ' . $e->getMessage());
        return 0;
    }

    return $updated;
}

/**
 * Gather side-by-side comparison data for a set of candidate seeker IDs
 * who have applied to this company's jobs.
 *
 * @param array<int> $seekerIds
 * @return array<int,array>
 */
function compare_candidates_data(int $companyId, array $seekerIds): array
{
    if (empty($seekerIds)) return [];

    // Only consider seekers who actually applied to this company
    $placeholders = implode(',', array_fill(0, count($seekerIds), '?'));
    $stmt = db()->prepare("
        SELECT DISTINCT a.seeker_id
        FROM applications a
        JOIN jobs j ON j.job_id = a.job_id
        WHERE j.company_id = ? AND a.seeker_id IN ($placeholders)
    ");
    $stmt->execute(array_merge([$companyId], $seekerIds));
    $valid = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    if (empty($valid)) return [];

    $result = [];
    foreach ($valid as $sid) {
        $stmt = db()->prepare("
            SELECT js.*, u.user_name, u.user_email, u.user_location, u.user_phone
            FROM job_seekers js
            JOIN users u ON u.user_id = js.user_id
            WHERE js.seeker_id = :s LIMIT 1
        ");
        $stmt->execute([':s' => $sid]);
        $profile = $stmt->fetch();
        if (!$profile) continue;

        // CV + skills
        $cv = get_active_cv($sid);
        $skills = [];
        $extraction = null;
        if ($cv) {
            $analysis = get_cv_analysis((int) $cv['cv_id']);
            $extraction = $analysis['extraction'];
            $skills = $analysis['skills'];
        }

        // Applications to this company
        $stmt = db()->prepare("
            SELECT a.application_id, a.status, a.applied_at, j.job_title
            FROM applications a
            JOIN jobs j ON j.job_id = a.job_id
            WHERE a.seeker_id = :s AND j.company_id = :c
            ORDER BY a.applied_at DESC
        ");
        $stmt->execute([':s' => $sid, ':c' => $companyId]);
        $apps = $stmt->fetchAll();

        // Experience from CV JSON
        $est_years = null;
        $job_titles_from_cv = [];
        if ($extraction && !empty($extraction['extracted_experience'])) {
            $exp = json_decode($extraction['extracted_experience'], true);
            if (is_array($exp)) {
                $est_years = $exp['estimated_years'] ?? null;
                $job_titles_from_cv = $exp['job_titles'] ?? [];
            }
        }

        // Education from CV JSON
        $edu_levels = [];
        if ($extraction && !empty($extraction['extracted_education'])) {
            $edu = json_decode($extraction['extracted_education'], true);
            if (is_array($edu)) $edu_levels = $edu['levels'] ?? [];
        }

        // Certifications from CV JSON
        $certs = [];
        if ($extraction && !empty($extraction['extracted_certs'])) {
            $certArr = json_decode($extraction['extracted_certs'], true);
            if (is_array($certArr)) $certs = $certArr;
        }

        $result[$sid] = [
            'seeker_id'         => $sid,
            'name'              => $profile['user_name'],
            'email'             => $profile['user_email'],
            'phone'             => $profile['user_phone'],
            'location'          => $profile['user_location'],
            'headline'          => $profile['seeker_headline'],
            'bio'               => $profile['seeker_bio'],
            'education_level'   => $profile['education_level'],
            'years_experience'  => (int) ($profile['years_experience'] ?? 0),
            'linkedin_url'      => $profile['linkedin_url'],
            'portfolio_url'     => $profile['portfolio_url'],
            'cv'                => $cv,
            'skills'            => $skills,
            'education_from_cv' => $edu_levels,
            'experience_from_cv'=> $job_titles_from_cv,
            'est_years_from_cv' => $est_years,
            'certifications'    => $certs,
            'applications'      => $apps,
        ];
    }

    return $result;
}

/* ============================================================
   Phase 9 additions — admin helpers
   ============================================================ */

/**
 * Write an admin action log. Best-effort.
 */
function admin_log(string $actionType, string $target = '', string $details = ''): void
{
    try {
        $adminId = null;
        $u = current_user();
        if ($u && ($u['user_role'] ?? '') === 'admin') {
            $adminId = (int) $u['user_id'];
        }
        db()->prepare("
            INSERT INTO admin_activity_logs (admin_user_id, action_type, action_target, action_details, ip_address)
            VALUES (:a, :t, :tg, :d, :ip)
        ")->execute([
            ':a'  => $adminId,
            ':t'  => $actionType,
            ':tg' => $target,
            ':d'  => $details,
            ':ip' => client_ip(),
        ]);
    } catch (Throwable $e) {
        error_log('admin_log failed: ' . $e->getMessage());
    }
}

/**
 * Require admin role.
 */
function require_admin(): array
{
    return require_role('admin');
}

/**
 * Admin dashboard stats.
 */
function admin_stats(): array
{
    $pdo = db();
    $out = [
        'seekers'   => 0,
        'companies' => 0,
        'jobs_open' => 0,
        'apps'      => 0,
        'pending_verifications' => 0,
        'open_reports' => 0,
        'total_users' => 0,
        'active_users' => 0,
    ];
    try {
        $out['seekers']   = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE user_role='seeker' AND is_active=1")->fetchColumn();
        $out['companies'] = (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE verification_status='verified' AND is_active=1")->fetchColumn();
        $out['jobs_open'] = (int) $pdo->query("SELECT COUNT(*) FROM jobs WHERE job_status='open' AND (application_deadline IS NULL OR application_deadline >= CURDATE())")->fetchColumn();
        $out['apps']      = (int) $pdo->query("SELECT COUNT(*) FROM applications")->fetchColumn();
        $out['pending_verifications'] = (int) $pdo->query("SELECT COUNT(*) FROM companies WHERE verification_status='pending'")->fetchColumn();
        $out['open_reports'] = (int) $pdo->query("SELECT COUNT(*) FROM reported_items WHERE report_status='open'")->fetchColumn();
        $out['total_users'] = (int) $pdo->query("SELECT COUNT(*) FROM users")->fetchColumn();
        $out['active_users'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE is_active=1")->fetchColumn();
    } catch (Throwable $e) { /* ignore */ }
    return $out;
}

/**
 * Fetch a company row joined with its user + verification history.
 */
function admin_get_company_full(int $companyId): ?array
{
    $stmt = db()->prepare("
        SELECT c.*, u.user_name AS contact_name, u.user_email AS contact_email,
               u.user_id, u.last_login, u.is_active AS user_active
        FROM companies c
        JOIN users u ON u.user_id = c.user_id
        WHERE c.company_id = :c
        LIMIT 1
    ");
    $stmt->execute([':c' => $companyId]);
    $company = $stmt->fetch();
    if (!$company) return null;

    $stmt = db()->prepare("
        SELECT v.*, u.user_name AS actor_name
        FROM company_verifications v
        LEFT JOIN users u ON u.user_id = v.action_by_user_id
        WHERE v.company_id = :c
        ORDER BY v.created_at DESC
    ");
    $stmt->execute([':c' => $companyId]);
    $verifications = $stmt->fetchAll();

    return ['company' => $company, 'verifications' => $verifications];
}

/**
 * Approve, reject, suspend or reinstate a company.
 */
function admin_set_company_status(int $companyId, string $action, string $notes = ''): array
{
    $valid = [
        'approve'   => 'verified',
        'reject'    => 'rejected',
        'suspend'   => 'suspended',
        'reinstate' => 'verified',
        'pending'   => 'pending',
    ];
    if (!isset($valid[$action])) {
        return ['success' => false, 'error' => 'Invalid action.'];
    }
    $newStatus = $valid[$action];

    $stmt = db()->prepare("SELECT * FROM companies WHERE company_id = :c LIMIT 1");
    $stmt->execute([':c' => $companyId]);
    $company = $stmt->fetch();
    if (!$company) return ['success' => false, 'error' => 'Company not found.'];

    $pdo = db();
    try {
        $pdo->beginTransaction();

        $pdo->prepare("UPDATE companies SET verification_status = :s WHERE company_id = :c")
            ->execute([':s' => $newStatus, ':c' => $companyId]);

        // Deactivate company user when rejected or suspended; reactivate on approve/reinstate
        $userActive = in_array($action, ['approve','reinstate'], true) ? 1 : ($action === 'reject' ? 0 : null);
        if ($userActive !== null) {
            $pdo->prepare("UPDATE users SET is_active = :a WHERE user_id = :u")
                ->execute([':a' => $userActive, ':u' => (int) $company['user_id']]);
        }

        // Verification history row (one per admin action)
        $admin = current_user();
        $pdo->prepare("
            INSERT INTO company_verifications (company_id, action, action_by_user_id, notes)
            VALUES (:c, :a, :by, :n)
        ")->execute([
            ':c'  => $companyId,
            ':a'  => $action === 'approve' ? 'approved'
                      : ($action === 'reject' ? 'rejected'
                      : ($action === 'suspend' ? 'suspended'
                      : ($action === 'reinstate' ? 'reinstated' : 'submitted'))),
            ':by' => $admin ? (int) $admin['user_id'] : null,
            ':n'  => $notes,
        ]);

        // Notify the company's user
        $title = [
            'approve'   => 'Company verified',
            'reject'    => 'Company verification rejected',
            'suspend'   => 'Company account suspended',
            'reinstate' => 'Company account reinstated',
            'pending'   => 'Company verification reset to pending',
        ][$action];
        $body = $notes !== '' ? $notes : 'The administrator has updated your company status.';
        notify_user((int) $company['user_id'], $title, $body, '/company/dashboard.php', 'verification');

        $pdo->commit();
        admin_log('company_' . $action, 'company:' . $companyId, $company['company_name'] . ' → ' . $newStatus . ($notes ? ' | ' . $notes : ''));
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        error_log('admin_set_company_status failed: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Could not update company. Please try again.'];
    }
}

/**
 * Toggle or set a user's active state. Also logs the admin action.
 */
function admin_set_user_active(int $userId, int $active): array
{
    $stmt = db()->prepare("SELECT * FROM users WHERE user_id = :u LIMIT 1");
    $stmt->execute([':u' => $userId]);
    $user = $stmt->fetch();
    if (!$user) return ['success' => false, 'error' => 'User not found.'];

    // Prevent admin from deactivating themselves
    $me = current_user();
    if ($me && (int) $me['user_id'] === $userId && $active === 0) {
        return ['success' => false, 'error' => 'You cannot deactivate your own account.'];
    }

    try {
        db()->prepare("UPDATE users SET is_active = :a WHERE user_id = :u")
            ->execute([':a' => $active ? 1 : 0, ':u' => $userId]);
        admin_log($active ? 'user_activate' : 'user_deactivate', 'user:' . $userId, $user['user_email']);
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        error_log('admin_set_user_active failed: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Could not update user.'];
    }
}

/**
 * Remove (soft) or restore a job.
 */
function admin_set_job_status(int $jobId, string $newStatus, string $reason = ''): array
{
    if (!in_array($newStatus, ['open', 'closed', 'removed', 'draft'], true)) {
        return ['success' => false, 'error' => 'Invalid status.'];
    }
    $stmt = db()->prepare("SELECT j.*, c.user_id AS company_user_id, c.company_name FROM jobs j JOIN companies c ON c.company_id = j.company_id WHERE j.job_id = :j LIMIT 1");
    $stmt->execute([':j' => $jobId]);
    $job = $stmt->fetch();
    if (!$job) return ['success' => false, 'error' => 'Job not found.'];

    try {
        db()->prepare("UPDATE jobs SET job_status = :s WHERE job_id = :j")
            ->execute([':s' => $newStatus, ':j' => $jobId]);

        // Notify company owner
        if (!empty($job['company_user_id'])) {
            $label = ucfirst($newStatus);
            notify_user(
                (int) $job['company_user_id'],
                'Job status updated by admin',
                'Your job "' . $job['job_title'] . '" is now: ' . $label . ($reason !== '' ? '. Reason: ' . $reason : ''),
                '/company/manage_jobs.php',
                'moderation'
            );
        }

        admin_log('job_status_' . $newStatus, 'job:' . $jobId,
            $job['job_title'] . ' (' . $job['company_name'] . ')' . ($reason ? ' | ' . $reason : ''));
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        error_log('admin_set_job_status failed: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Could not update job.'];
    }
}

/**
 * Resolve a reported item.
 */
function admin_resolve_report(int $reportId, string $status, string $note = ''): array
{
    if (!in_array($status, ['reviewed', 'dismissed', 'action_taken'], true)) {
        return ['success' => false, 'error' => 'Invalid status.'];
    }
    $stmt = db()->prepare("SELECT * FROM reported_items WHERE report_id = :r LIMIT 1");
    $stmt->execute([':r' => $reportId]);
    $report = $stmt->fetch();
    if (!$report) return ['success' => false, 'error' => 'Report not found.'];

    try {
        $admin = current_user();
        db()->prepare("
            UPDATE reported_items
            SET report_status = :s, reviewed_by_user_id = :by
            WHERE report_id = :r
        ")->execute([
            ':s'  => $status,
            ':by' => $admin ? (int) $admin['user_id'] : null,
            ':r'  => $reportId,
        ]);
        admin_log('report_' . $status, 'report:' . $reportId,
            $report['report_type'] . ':' . $report['report_target_id'] . ($note ? ' | ' . $note : ''));
        return ['success' => true, 'error' => null];
    } catch (Throwable $e) {
        error_log('admin_resolve_report failed: ' . $e->getMessage());
        return ['success' => false, 'error' => 'Could not update report.'];
    }
}

/**
 * Update a single system_settings value.
 */
function admin_set_setting(string $key, string $value): bool
{
    try {
        db()->prepare("
            INSERT INTO system_settings (setting_key, setting_value)
            VALUES (:k, :v)
            ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)
        ")->execute([':k' => $key, ':v' => $value]);
        admin_log('setting_update', $key, 'Updated to: ' . mb_substr($value, 0, 200));
        return true;
    } catch (Throwable $e) {
        error_log('admin_set_setting failed: ' . $e->getMessage());
        return false;
    }
}

/* ============================================================
   Phase 10 additions — notifications + email, runtime weights, maintenance
   ============================================================ */

/**
 * Send an email if the user has a valid address. Best-effort.
 */
function email_user(int $userId, string $subject, string $body): void
{
    require_once __DIR__ . '/mailer.php';
    $email = user_email_by_id($userId);
    if ($email) {
        send_email($email, $subject, $body);
    }
}

/**
 * Combined in-platform notification + email. Use this for critical events.
 * The in-platform notification always fires; the email is best-effort.
 */
function notify_and_email(int $userId, string $title, string $body = '', string $link = '', string $type = 'general'): void
{
    notify_user($userId, $title, $body, $link, $type);

    // Build a simple email body
    $emailBody = $title . "\n\n" . ($body ?: '') . "\n\n";
    if ($link !== '') {
        $emailBody .= "View: " . APP_URL . $link . "\n\n";
    }
    $emailBody .= "— " . APP_NAME . "\n" . APP_URL;
    email_user($userId, '[' . APP_NAME . '] ' . $title, $emailBody);
}

/**
 * Effective matching weights. Reads from system_settings with fallback to
 * MATCH_WEIGHTS constant. Normalizes so the 5 weights always sum to 100.
 */
function match_weights(): array
{
    $keys = ['skills','keywords','education','experience','certifications'];
    $w = [];
    $total = 0;
    foreach ($keys as $k) {
        $val = (int) setting('match_weight_' . $k, MATCH_WEIGHTS[$k] ?? 0);
        $w[$k] = max(0, $val);
        $total += $w[$k];
    }
    // If admin wiped all weights, fall back to defaults
    if ($total <= 0) {
        return MATCH_WEIGHTS;
    }
    // Normalize to sum 100 (in case admin entered values that don't sum exactly)
    if ($total !== 100) {
        $scale = 100 / $total;
        foreach ($w as $k => $v) {
            $w[$k] = round($v * $scale, 2);
        }
    }
    return $w;
}

/**
 * Is maintenance mode currently enabled?
 */
function is_maintenance_mode(): bool
{
    return (string) setting('maintenance_mode', '0') === '1';
}

/**
 * Should the current request bypass maintenance mode?
 * Admins and specific auth paths always bypass.
 */
function maintenance_request_exempt(): bool
{
    $user = current_user();
    if ($user && ($user['user_role'] ?? '') === 'admin') {
        return true;
    }
    $uri = $_SERVER['REQUEST_URI'] ?? '';
    $path = parse_url($uri, PHP_URL_PATH) ?: '';
    // Strip APP_URL base path if present
    $base = parse_url(APP_URL, PHP_URL_PATH) ?: '';
    if ($base !== '' && str_starts_with($path, $base)) {
        $path = substr($path, strlen($base));
    }
    foreach (MAINTENANCE_EXEMPT_PATHS as $exempt) {
        if (str_starts_with($path, $exempt)) return true;
    }
    return false;
}

/**
 * Clean up expired password reset tokens. Called on login.
 */
function cleanup_expired_tokens(): void
{
    try {
        db()->prepare("DELETE FROM password_resets WHERE expires_at < NOW() OR used = 1")->execute();
    } catch (Throwable $e) { /* ignore */ }
}
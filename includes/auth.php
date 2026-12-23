<?php
require_once __DIR__ . '/functions.php';

/**
 * Start session with hardened cookie params. Safe to call multiple times.
 */
function auth_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(SESSION_NAME);
    session_set_cookie_params([
        'lifetime' => SESSION_LIFETIME,
        'path'     => '/',
        'domain'   => '',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/**
 * Current logged-in user array (from session) or null.
 * Also enforces idle timeout and validates the session user still exists + active.
 *
 * Phase 10: if maintenance mode is on and the request isn't exempt, non-admin
 * users are redirected to /maintenance.php.
 */
function current_user(): ?array
{
    auth_session_start();

    if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
        // Maintenance check for guests too
        maybe_redirect_maintenance(null);
        return null;
    }

    // Idle timeout
    $last = $_SESSION['last_activity'] ?? 0;
    if ($last && (time() - $last) > SESSION_IDLE_TIMEOUT) {
        logout_user();
        maybe_redirect_maintenance(null);
        return null;
    }
    $_SESSION['last_activity'] = time();

    // Refresh from DB (cheap; keeps role/is_active in sync)
    static $refreshed = false;
    if (!$refreshed) {
        $refreshed = true;
        try {
            $stmt = db()->prepare("SELECT user_id, user_name, user_email, user_role, is_active FROM users WHERE user_id = :id LIMIT 1");
            $stmt->execute([':id' => (int) $_SESSION['user']['user_id']]);
            $row = $stmt->fetch();
            if (!$row || (int) $row['is_active'] !== 1) {
                logout_user();
                return null;
            }
            $_SESSION['user']['user_name']  = $row['user_name'];
            $_SESSION['user']['user_email'] = $row['user_email'];
            $_SESSION['user']['user_role']  = $row['user_role'];
        } catch (Throwable $e) {
            // DB down — trust the session rather than logging the user out
        }
    }

    // Maintenance check with the refreshed user
    maybe_redirect_maintenance($_SESSION['user']);

    return $_SESSION['user'];
}

/**
 * If maintenance mode is on and the request isn't exempt, send the visitor
 * to the maintenance page. Admins and exempt paths (login/logout/admin) pass.
 */
function maybe_redirect_maintenance(?array $user): void
{
    try {
        if (!is_maintenance_mode()) return;
        if ($user && ($user['user_role'] ?? '') === 'admin') return;
        if (maintenance_request_exempt()) return;

        // Don't redirect if we're already on the maintenance page or an asset
        $uri = $_SERVER['REQUEST_URI'] ?? '';
        if (str_contains($uri, '/maintenance.php')) return;
        if (str_contains($uri, '/assets/')) return;

        redirect(APP_URL . '/maintenance.php');
    } catch (Throwable $e) {
        // Never break auth if the settings table is missing
    }
}

/**
 * Log in a user by DB row. Regenerates session id (prevents fixation).
 */
function login_user(array $userRow): void
{
    auth_session_start();
    session_regenerate_id(true);

    $_SESSION['user'] = [
        'user_id'    => (int) $userRow['user_id'],
        'user_name'  => $userRow['user_name'],
        'user_email' => $userRow['user_email'],
        'user_role'  => $userRow['user_role'],
    ];
    $_SESSION['last_activity'] = time();

    // Update last_login
    try {
        db()->prepare("UPDATE users SET last_login = NOW() WHERE user_id = :id")
            ->execute([':id' => (int) $userRow['user_id']]);
    } catch (Throwable $e) { /* non-fatal */ }

    // Phase 10: housekeeping on login
    cleanup_expired_tokens();
}

/**
 * Destroy the session completely.
 */
function logout_user(): void
{
    auth_session_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'] ?? '/',
            $params['domain'] ?? '',
            $params['secure'] ?? false,
            $params['httponly'] ?? true
        );
    }
    session_destroy();
}

/**
 * Require any logged-in user. Redirects to login if not.
 */
function require_login(): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? APP_URL . '/index.php';
        redirect(APP_URL . '/auth/login.php');
    }
    return $user;
}

/**
 * Require a specific role. Redirects to their own dashboard if wrong role,
 * or to login if not authenticated.
 */
function require_role(string $role): array
{
    $user = current_user();
    if (!$user) {
        $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? APP_URL . '/index.php';
        redirect(APP_URL . '/auth/login.php');
    }
    if ($user['user_role'] !== $role) {
        redirect(dashboard_url_for_role($user['user_role']));
    }
    return $user;
}

/**
 * Where to send a user after login based on role.
 */
function dashboard_url_for_role(string $role): string
{
    switch ($role) {
        case 'admin':   return APP_URL . '/admin/dashboard.php';
        case 'company': return APP_URL . '/company/dashboard.php';
        case 'seeker':
        default:        return APP_URL . '/seeker/dashboard.php';
    }
}

/**
 * Find a user by email (for login / password reset).
 */
function find_user_by_email(string $email): ?array
{
    $stmt = db()->prepare("SELECT * FROM users WHERE user_email = :email LIMIT 1");
    $stmt->execute([':email' => strtolower(trim($email))]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Find a user by id.
 */
function find_user_by_id(int $id): ?array
{
    $stmt = db()->prepare("SELECT * FROM users WHERE user_id = :id LIMIT 1");
    $stmt->execute([':id' => $id]);
    $row = $stmt->fetch();
    return $row ?: null;
}
<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

if (current_user()) {
    redirect(dashboard_url_for_role(current_user()['user_role']));
}

$errors = [];
$pageTitle = 'Log In';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    }

    if (!rate_limit('login', 10, 300)) {
        $errors[] = 'Too many login attempts. Please wait 5 minutes and try again.';
    }

    $email    = strtolower(clean($_POST['email'] ?? ''));
    $password = (string) ($_POST['password'] ?? '');

    set_old(['email' => $email]);

    if (!$errors) {
        if ($email === '' || $password === '') {
            $errors[] = 'Please enter your email and password.';
        } elseif (!is_valid_email($email)) {
            $errors[] = 'Please enter a valid email address.';
        }
    }

    if (!$errors) {
        $user = find_user_by_email($email);
        if (!$user || !password_verify($password, $user['user_password'])) {
            // Generic message — never reveal whether the email exists
            $errors[] = 'Invalid email or password.';
        } elseif ((int) $user['is_active'] !== 1) {
            $errors[] = 'Your account has been suspended. Please contact support.';
        } else {
            // Rehash if the algorithm/cost has changed (future-proofing)
            if (password_needs_rehash($user['user_password'], PASSWORD_DEFAULT)) {
                try {
                    db()->prepare("UPDATE users SET user_password = :p WHERE user_id = :id")
                        ->execute([
                            ':p'  => password_hash($password, PASSWORD_DEFAULT),
                            ':id' => (int) $user['user_id'],
                        ]);
                } catch (Throwable $e) { /* non-fatal */ }
            }

            login_user($user);
            clear_old();

            // Honour redirect_after_login if set, else role dashboard
            $dest = $_SESSION['redirect_after_login'] ?? null;
            unset($_SESSION['redirect_after_login']);
            if ($dest && str_starts_with($dest, '/')) {
                redirect(APP_URL . $dest);
            }
            redirect(dashboard_url_for_role($user['user_role']));
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-wrap">
    <div class="auth-card">
        <h1>Log in</h1>
        <p class="muted">Welcome back. Enter your credentials to continue.</p>

        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <ul style="margin:0;padding-left:1.1rem;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label class="form-label" for="email">Email address</label>
                <input class="form-control" id="email" name="email" type="email" required
                       value="<?= e(old('email')) ?>" placeholder="you@example.com" autofocus>
            </div>

            <div class="form-group">
                <label class="form-label" for="password">Password</label>
                <input class="form-control" id="password" name="password" type="password" required>
            </div>

            <div class="flex items-center justify-between mb-3">
                <label class="small" style="display:flex;align-items:center;gap:.4rem;">
                    <input type="checkbox" name="remember"> Remember me
                </label>
                <a class="small" href="<?= e(APP_URL) ?>/auth/forgot_password.php">Forgot password?</a>
            </div>

            <button type="submit" class="btn btn-primary btn-block btn-lg">Log in</button>
        </form>

        <p class="small muted text-center mt-3 mb-0">
            New to JobMatch? <a href="<?= e(APP_URL) ?>/auth/register.php">Create a job seeker account</a>
            &nbsp;·&nbsp; <a href="<?= e(APP_URL) ?>/auth/company_register.php">Register a company</a>
        </p>
    </div>
</section>

<?php
clear_old();
require_once __DIR__ . '/../includes/footer.php';
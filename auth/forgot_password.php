<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Forgot Password';
$done = false;
$devLink = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        flash('danger', 'Your session expired. Please try again.');
        redirect(APP_URL . '/auth/forgot_password.php');
    }

    $email = strtolower(clean($_POST['email'] ?? ''));

    if (!is_valid_email($email)) {
        flash('danger', 'Please enter a valid email address.');
        redirect(APP_URL . '/auth/forgot_password.php');
    }

    $user = find_user_by_email($email);

    // Always show the same message whether or not the email exists (anti-enumeration)
    if ($user) {
        try {
            $token = bin2hex(random_bytes(32));
            $expires = date('Y-m-d H:i:s', time() + 3600); // 1 hour

            db()->prepare("
                INSERT INTO password_resets (user_id, reset_token, expires_at)
                VALUES (:uid, :tok, :exp)
            ")->execute([
                ':uid' => (int) $user['user_id'],
                ':tok' => hash('sha256', $token),  // store hash, not raw token
                ':exp' => $expires,
            ]);

            // In production: send email via PHPMailer. For local XAMPP dev,
            // we display the link directly so you can test without SMTP.
            $resetUrl = APP_URL . '/auth/reset_password.php?token=' . $token . '&email=' . urlencode($email);
            if (APP_ENV === 'development') {
                $devLink = $resetUrl;
            }
            // Log the "email"
            db()->prepare("
                INSERT INTO email_log (to_email, subject, body, status, sent_at)
                VALUES (:to, :subj, :body, 'queued', NOW())
            ")->execute([
                ':to'   => $email,
                ':subj' => APP_NAME . ' password reset',
                ':body' => "Use this link to reset your password: $resetUrl",
            ]);
        } catch (Throwable $e) {
            error_log('Password reset error: ' . $e->getMessage());
        }
    }

    $done = true;
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-wrap">
    <div class="auth-card">
        <h1>Forgot your password?</h1>
        <p class="muted">Enter your email and we'll send you a link to reset it.</p>

        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if ($done): ?>
            <div class="alert alert-success">
                If an account exists for that email, a reset link has been sent.
                The link is valid for 1 hour.
            </div>
            <?php if ($devLink): ?>
                <div class="alert alert-info">
                    <strong>Development mode:</strong> SMTP is not configured, so here is your reset link:<br>
                    <a href="<?= e($devLink) ?>" style="word-break:break-all;"><?= e($devLink) ?></a>
                </div>
            <?php endif; ?>
            <a href="<?= e(APP_URL) ?>/auth/login.php" class="btn btn-primary btn-block">Back to login</a>
        <?php else: ?>
            <form method="post" novalidate>
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <div class="form-group">
                    <label class="form-label" for="email">Email address</label>
                    <input class="form-control" id="email" name="email" type="email" required autofocus>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Send reset link</button>
            </form>
            <p class="small muted text-center mt-3 mb-0">
                Remembered it? <a href="<?= e(APP_URL) ?>/auth/login.php">Back to login</a>
            </p>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
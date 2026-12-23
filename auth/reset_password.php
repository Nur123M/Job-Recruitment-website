<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

$pageTitle = 'Reset Password';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$email = $_GET['email'] ?? $_POST['email'] ?? '';

$errors = [];
$validToken = false;
$userId = null;

if ($token !== '') {
    try {
        $stmt = db()->prepare("
            SELECT pr.reset_id, pr.user_id, pr.expires_at, pr.used
            FROM password_resets pr
            JOIN users u ON u.user_id = pr.user_id
            WHERE pr.reset_token = :tok AND u.user_email = :email
            ORDER BY pr.reset_id DESC
            LIMIT 1
        ");
        $stmt->execute([
            ':tok'   => hash('sha256', $token),
            ':email' => strtolower(trim($email)),
        ]);
        $row = $stmt->fetch();

        if ($row && (int) $row['used'] === 0 && strtotime($row['expires_at']) > time()) {
            $validToken = true;
            $userId = (int) $row['user_id'];
        }
    } catch (Throwable $e) {
        error_log('Reset token lookup failed: ' . $e->getMessage());
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    }
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    if (!$validToken) {
        $errors[] = 'This reset link is invalid or has expired.';
    } else {
        if ($pwErr = validate_password($password)) {
            $errors[] = $pwErr;
        }
        if ($password !== $confirm) {
            $errors[] = 'Passwords do not match.';
        }
    }

    if (!$errors && $validToken && $userId) {
        try {
            $pdo = db();
            $pdo->beginTransaction();

            $pdo->prepare("UPDATE users SET user_password = :p WHERE user_id = :id")
                ->execute([
                    ':p'  => password_hash($password, PASSWORD_DEFAULT),
                    ':id' => $userId,
                ]);

            $pdo->prepare("UPDATE password_resets SET used = 1 WHERE user_id = :id AND used = 0")
                ->execute([':id' => $userId]);

            $pdo->commit();

            flash('success', 'Your password has been reset. You can now log in.');
            redirect(APP_URL . '/auth/login.php');
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Password reset failed: ' . $e->getMessage());
            $errors[] = 'Could not reset your password right now. Please try again.';
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-wrap">
    <div class="auth-card">
        <h1>Reset your password</h1>

        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if (!$validToken): ?>
            <div class="alert alert-danger">
                This reset link is invalid or has expired.
            </div>
            <a href="<?= e(APP_URL) ?>/auth/forgot_password.php" class="btn btn-primary btn-block">Request a new link</a>
        <?php else: ?>
            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-left:1.1rem;">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="post" novalidate>
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="token" value="<?= e($token) ?>">
                <input type="hidden" name="email" value="<?= e($email) ?>">

                <div class="form-group">
                    <label class="form-label" for="password">New password</label>
                    <input class="form-control" id="password" name="password" type="password" required>
                    <div class="form-hint">Min 8 chars, one letter + one number.</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm new password</label>
                    <input class="form-control" id="confirm_password" name="confirm_password" type="password" required>
                </div>
                <button type="submit" class="btn btn-primary btn-block btn-lg">Reset password</button>
            </form>
        <?php endif; ?>
    </div>
</section>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
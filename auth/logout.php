<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

// Accept only POST for logout (GET just shows a confirm page)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    logout_user();
    app_session_start();
    flash('success', 'You have been logged out.');
    redirect(APP_URL . '/index.php');
}

// GET: show a small confirmation page
$pageTitle = 'Log out';
require_once __DIR__ . '/../includes/header.php';
?>
<section class="auth-wrap">
    <div class="auth-card text-center">
        <h1>Log out?</h1>
        <p class="muted">You will need to log in again to access your dashboard.</p>
        <form method="post">
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
            <button type="submit" class="btn btn-primary btn-lg">Yes, log me out</button>
            <a href="<?= e(APP_URL) ?>/index.php" class="btn btn-ghost btn-lg">Cancel</a>
        </form>
    </div>
</section>
<?php require_once __DIR__ . '/../includes/footer.php'; ?>
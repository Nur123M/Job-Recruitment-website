<?php
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

// If maintenance mode is OFF, send home
if (!is_maintenance_mode()) {
    redirect(APP_URL . '/index.php');
}

// Admins can still access the rest of the site — send them to admin dashboard
$u = current_user();
if ($u && ($u['user_role'] ?? '') === 'admin') {
    redirect(APP_URL . '/admin/dashboard.php');
}

header('HTTP/1.1 503 Service Unavailable');
header('Retry-After: 3600');
$pageTitle = 'Under Maintenance';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/css/style.css">
</head>
<body>
<main>
    <section class="auth-wrap" style="min-height:100vh;">
        <div class="auth-card text-center">
            <div class="brand brand-maintenance" style="justify-content:center;margin-bottom:1rem;">
                <span class="brand-mark">J</span>
                <span class="brand-text">Job<span class="brand-accent">Match</span></span>
            </div>
            <h1>We're doing some maintenance</h1>
            <p class="muted">
                <?= e(setting('site_name', APP_NAME)) ?> is temporarily offline while we make some improvements.
                Please check back in a little while.
            </p>
            <p class="small muted">
                Need help? Contact
                <a href="mailto:<?= e(setting('contact_email', 'support@jobmatch.local')) ?>">
                    <?= e(setting('contact_email', 'support@jobmatch.local')) ?>
                </a>
            </p>
            <a href="<?= e(APP_URL) ?>/auth/login.php" class="btn btn-ghost">Admin login</a>
        </div>
    </section>
</main>
</body>
</html>
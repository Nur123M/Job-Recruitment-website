<?php
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

$pageTitle = 'Page not found';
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
    <section class="error-page">
        <div class="container text-center">
            <div class="error-code">404</div>
            <h1>We couldn't find that page</h1>
            <p class="muted" style="max-width:520px;margin:0 auto 1.5rem;">
                The page you're looking for doesn't exist, may have been moved,
                or the link may be broken.
            </p>
            <div class="flex gap-2 wrap" style="justify-content:center;">
                <a href="<?= e(APP_URL) ?>/index.php" class="btn btn-primary btn-lg">Back to homepage</a>
                <a href="<?= e(APP_URL) ?>/jobs.php" class="btn btn-ghost btn-lg">Browse jobs</a>
            </div>
        </div>
    </section>
</main>
</body>
</html>
<?php
if (!defined('APP_NAME')) {
    require_once __DIR__ . '/../config/constants.php';
}
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';
$pageTitle = $pageTitle ?? APP_NAME;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= e(APP_NAME) ?></title>
    <link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='20' fill='%230f2a52'/><text x='50' y='68' font-size='56' text-anchor='middle' fill='%23f4b400' font-family='Arial' font-weight='bold'>J</text></svg>">
</head>
<body>
<header class="navbar">
    <div class="container nav-row">
        <a href="<?= e(APP_URL) ?>/index.php" class="brand">
            <span class="brand-mark">J</span>
            <span class="brand-text">Job<span class="brand-accent">Match</span></span>
        </a>
        <input type="checkbox" id="nav-toggle" class="nav-toggle">
        <label for="nav-toggle" class="nav-burger" aria-label="Menu">
            <span></span><span></span><span></span>
        </label>
        <nav class="nav-links" aria-label="Main navigation">
            <a href="<?= e(APP_URL) ?>/index.php">Home</a>
            <a href="<?= e(APP_URL) ?>/jobs.php">Find Jobs</a>
            <a href="<?= e(APP_URL) ?>/auth/company_register.php">For Employers</a>
            <?php if (current_user()): ?>
                <a href="<?= e(APP_URL) ?>/auth/logout.php" class="btn btn-outline">Logout</a>
            <?php else: ?>
                <a href="<?= e(APP_URL) ?>/auth/login.php" class="btn btn-outline">Login</a>
                <a href="<?= e(APP_URL) ?>/auth/register.php" class="btn btn-primary">Register</a>
            <?php endif; ?>
        </nav>
    </div>
</header>
<main>
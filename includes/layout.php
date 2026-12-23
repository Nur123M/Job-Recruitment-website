<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/auth.php';

/**
 * Render the shared role-area shell: topbar + sidebar + <main>.
 * $role: 'seeker' | 'company' | 'admin'
 * $active: current nav key (matches array key in nav_for_role)
 */
function render_area_header(string $role, string $active, string $title, array $user): void
{
    $nav = nav_for_role($role);
    $pageTitle = $title . ' · ' . APP_NAME;

    // Fetch unread notifications count
    $unread = 0;
    try {
        $stmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :u AND is_read = 0");
        $stmt->execute([':u' => (int) $user['user_id']]);
        $unread = (int) $stmt->fetchColumn();
    } catch (Throwable $e) { /* ignore */ }

    ?><!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
    <link rel="stylesheet" href="<?= e(ASSETS_URL) ?>/css/style.css">
    <link rel="icon" href="data:image/svg+xml,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 100 100'><rect width='100' height='100' rx='20' fill='%230f2a52'/><text x='50' y='68' font-size='56' text-anchor='middle' fill='%23f4b400' font-family='Arial' font-weight='bold'>J</text></svg>">
</head>
<body class="area-body">
<header class="area-topbar">
    <div class="area-topbar-inner">
        <label for="sidebar-toggle" class="area-burger" aria-label="Toggle menu">
            <span></span><span></span><span></span>
        </label>
        <a href="<?= e(APP_URL) ?>/index.php" class="brand">
            <span class="brand-mark">J</span>
            <span class="brand-text">Job<span class="brand-accent">Match</span></span>
        </a>
        <div class="area-topbar-right">
            <span class="area-role-badge"><?= e(ucfirst($role)) ?></span>
            <span class="area-user"><?= e($user['user_name']) ?></span>
            <a href="<?= e(APP_URL) ?>/auth/logout.php" class="btn btn-outline btn-sm">Logout</a>
        </div>
    </div>
</header>

<div class="area-shell">
    <input type="checkbox" id="sidebar-toggle" class="area-sidebar-toggle">
    <aside class="area-sidebar">
        <nav class="area-nav">
            <?php foreach ($nav as $key => $item): ?>
                <?php
                $isActive = ($key === $active);
                $hasBadge = ($key === 'notifications' && $unread > 0);
                ?>
                <a class="area-nav-item <?= $isActive ? 'active' : '' ?>"
                   href="<?= e(APP_URL . $item['url']) ?>">
                    <span class="area-nav-icon" aria-hidden="true"><?= $item['icon'] ?></span>
                    <span class="area-nav-label"><?= e($item['label']) ?></span>
                    <?php if ($hasBadge): ?>
                        <span class="area-nav-badge"><?= (int) $unread ?></span>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </aside>

    <main class="area-main">
        <div class="area-content">
            <div class="area-heading">
                <h1><?= e($title) ?></h1>
            </div>
            <?php foreach (get_flashes() as $f): ?>
                <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
            <?php endforeach; ?>
<?php
}

function render_area_footer(): void
{
    ?>
        </div>
    </main>
</div>
<script src="<?= e(ASSETS_URL) ?>/js/main.js"></script>
</body>
</html>
<?php
}

/**
 * Nav definition per role. Keys are used as the $active identifier.
 */
function nav_for_role(string $role): array
{
    if ($role === 'seeker') {
        return [
            'dashboard'      => ['label' => 'Dashboard',       'url' => '/seeker/dashboard.php',      'icon' => '▦'],
            'profile'        => ['label' => 'My Profile',      'url' => '/seeker/profile.php',        'icon' => '◉'],
            'cv'             => ['label' => 'My CV',           'url' => '/seeker/upload_cv.php',      'icon' => '⬆'],
            'recommended'    => ['label' => 'Recommended',     'url' => '/seeker/recommended_jobs.php','icon' => '★'],
            'search'         => ['label' => 'Find Jobs',       'url' => '/seeker/search_jobs.php',    'icon' => '⌕'],
            'applications'   => ['label' => 'Applications',    'url' => '/seeker/applications.php',   'icon' => '▤'],
            'saved'          => ['label' => 'Saved Jobs',      'url' => '/seeker/saved_jobs.php',     'icon' => '♡'],
            'notifications'  => ['label' => 'Notifications',   'url' => '/seeker/notifications.php',  'icon' => '◔'],
        ];
    }
    if ($role === 'company') {
        return [
            'dashboard'      => ['label' => 'Dashboard',       'url' => '/company/dashboard.php',     'icon' => '▦'],
            'profile'        => ['label' => 'Company Profile', 'url' => '/company/profile.php',       'icon' => '◉'],
            'post_job'       => ['label' => 'Post a Job',      'url' => '/company/post_job.php',      'icon' => '＋'],
            'manage_jobs'    => ['label' => 'Manage Jobs',     'url' => '/company/manage_jobs.php',   'icon' => '▤'],
            'applications'   => ['label' => 'Applications',    'url' => '/company/applications.php',  'icon' => '✉'],
            'candidates'     => ['label' => 'Candidates',      'url' => '/company/candidates.php',    'icon' => '☺'],
            'notifications'  => ['label' => 'Notifications',   'url' => '/company/notifications.php', 'icon' => '◔'],
        ];
    }
    // admin
    return [
        'dashboard'    => ['label' => 'Dashboard',     'url' => '/admin/dashboard.php',    'icon' => '▦'],
        'users'        => ['label' => 'Users',         'url' => '/admin/users.php',        'icon' => '☺'],
        'companies'    => ['label' => 'Companies',     'url' => '/admin/companies.php',    'icon' => '▣'],
        'jobs'         => ['label' => 'Jobs',          'url' => '/admin/jobs.php',         'icon' => '▤'],
        'applications' => ['label' => 'Applications',  'url' => '/admin/applications.php', 'icon' => '✉'],
        'categories'   => ['label' => 'Categories',    'url' => '/admin/categories.php',   'icon' => '≡'],
        'reports'      => ['label' => 'Reports',       'url' => '/admin/reports.php',      'icon' => '⚑'],
        'logs'         => ['label' => 'Activity Logs', 'url' => '/admin/logs.php',         'icon' => '◷'],
        'settings'     => ['label' => 'Settings',      'url' => '/admin/settings.php',     'icon' => '⚙'],
    ];
}
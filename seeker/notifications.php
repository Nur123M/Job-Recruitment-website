<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');

// Mark as read (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    if ($action === 'mark_all_read') {
        db()->prepare("UPDATE notifications SET is_read = 1 WHERE user_id = :u")
            ->execute([':u' => (int) $user['user_id']]);
        flash('success', 'All notifications marked as read.');
    } elseif ($action === 'mark_one' && isset($_POST['notification_id'])) {
        db()->prepare("UPDATE notifications SET is_read = 1 WHERE notification_id = :n AND user_id = :u")
            ->execute([':n' => (int) $_POST['notification_id'], ':u' => (int) $user['user_id']]);
    }
    redirect(APP_URL . '/seeker/notifications.php');
}

$page = max(1, (int) ($_GET['page'] ?? 1));
$perPage = 20;
$offset = ($page - 1) * $perPage;

$stmt = db()->prepare("SELECT COUNT(*) FROM notifications WHERE user_id = :u");
$stmt->execute([':u' => (int) $user['user_id']]);
$total = (int) $stmt->fetchColumn();
$totalPages = max(1, (int) ceil($total / $perPage));

$stmt = db()->prepare("
    SELECT * FROM notifications
    WHERE user_id = :u
    ORDER BY is_read ASC, created_at DESC
    LIMIT :limit OFFSET :offset
");
$stmt->bindValue(':u', (int) $user['user_id'], PDO::PARAM_INT);
$stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$notifications = $stmt->fetchAll();

render_area_header('seeker', 'notifications', 'Notifications', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-3">
        <h3 class="mb-0">All notifications</h3>
        <form method="post" style="margin:0;">
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="action" value="mark_all_read">
            <button type="submit" class="btn btn-ghost btn-sm">Mark all as read</button>
        </form>
    </div>

    <?php if (empty($notifications)): ?>
        <p class="muted mb-0">No notifications yet.</p>
    <?php else: ?>
        <div class="mini-list">
            <?php foreach ($notifications as $n): ?>
                <div class="mini-row <?= (int) $n['is_read'] === 0 ? 'unread' : '' ?>">
                    <div>
                        <div class="strong"><?= e($n['notification_title']) ?></div>
                        <?php if ($n['notification_body']): ?>
                            <div class="small muted"><?= e($n['notification_body']) ?></div>
                        <?php endif; ?>
                        <div class="small muted"><?= e(time_ago($n['created_at'])) ?></div>
                    </div>
                    <div class="flex gap-1">
                        <?php if ($n['notification_link']): ?>
                            <a href="<?= e(APP_URL . $n['notification_link']) ?>" class="btn btn-ghost btn-sm">Open</a>
                        <?php endif; ?>
                        <?php if ((int) $n['is_read'] === 0): ?>
                            <form method="post" style="margin:0;">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="mark_one">
                                <input type="hidden" name="notification_id" value="<?= (int) $n['notification_id'] ?>">
                                <button type="submit" class="btn btn-ghost btn-sm">Mark read</button>
                            </form>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($totalPages > 1): ?>
            <nav class="pagination" aria-label="Pagination">
                <?php for ($i = 1; $i <= $totalPages; $i++): ?>
                    <?php if ($i === $page): ?>
                        <span class="active"><?= $i ?></span>
                    <?php else: ?>
                        <a href="<?= e(APP_URL) ?>/seeker/notifications.php?page=<?= $i ?>"><?= $i ?></a>
                    <?php endif; ?>
                <?php endfor; ?>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>
<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$activeCv = get_active_cv($seekerId);

render_area_header('seeker', 'cv', 'Extracted CV Text', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-2">
        <h3 class="mb-0">Extracted CV text</h3>
        <a href="<?= e(APP_URL) ?>/seeker/upload_cv.php" class="btn btn-ghost btn-sm">← Back to CV</a>
    </div>

    <?php if (!$activeCv): ?>
        <p class="muted">No active CV.</p>
    <?php else: ?>
        <?php
        $stmt = db()->prepare("SELECT extracted_text, extraction_status, extraction_error FROM cv_extracted_text WHERE cv_id = :cv LIMIT 1");
        $stmt->execute([':cv' => (int) $activeCv['cv_id']]);
        $ex = $stmt->fetch();
        ?>
        <?php if (!$ex || $ex['extraction_status'] !== 'success'): ?>
            <div class="alert alert-warning">
                No extracted text available. Status: <?= e(extraction_status_label($ex['extraction_status'] ?? 'pending')) ?>.
                <?php if (!empty($ex['extraction_error'])): ?>
                    <br>Reason: <?= e($ex['extraction_error']) ?>
                <?php endif; ?>
            </div>
        <?php else: ?>
            <p class="small muted"><?= number_format(strlen($ex['extracted_text'])) ?> characters extracted from <?= e($activeCv['cv_file_name']) ?>.</p>
            <pre class="cv-raw-text"><?= e($ex['extracted_text']) ?></pre>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php render_area_footer(); ?>
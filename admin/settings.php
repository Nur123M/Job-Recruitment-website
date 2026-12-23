<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $updates = $_POST['settings'] ?? [];
    if (is_array($updates)) {
        $count = 0;
        foreach ($updates as $k => $v) {
            if (is_string($k) && (is_string($v) || is_numeric($v))) {
                // Whitelist editable keys
                if (in_array($k, ['site_name','site_tagline','contact_email','contact_phone',
                                  'match_weight_skills','match_weight_keywords','match_weight_education',
                                  'match_weight_experience','match_weight_certifications',
                                  'max_cv_size_mb','max_logo_size_mb',
                                  'allow_company_registration','maintenance_mode'], true)) {
                    admin_set_setting($k, trim((string) $v));
                    $count++;
                }
            }
        }
        flash('success', "Updated $count setting(s).");
    } else {
        flash('danger', 'Invalid form submission.');
    }
    redirect(APP_URL . '/admin/settings.php');
}

$settings = [];
foreach ($pdo->query("SELECT setting_key, setting_value FROM system_settings ORDER BY setting_key")->fetchAll() as $row) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

render_area_header('admin', 'settings', 'Settings', $user);
?>

<div class="card">
    <h3>System settings</h3>
    <p class="small muted">Editable settings only. Any change is written to the admin activity log.</p>

    <form method="post">
        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">

        <h4>Site</h4>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Site name</label>
                <input class="form-control" type="text" name="settings[site_name]" value="<?= e($settings['site_name'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Tagline</label>
                <input class="form-control" type="text" name="settings[site_tagline]" value="<?= e($settings['site_tagline'] ?? '') ?>">
            </div>
        </div>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Contact email</label>
                <input class="form-control" type="email" name="settings[contact_email]" value="<?= e($settings['contact_email'] ?? '') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Contact phone</label>
                <input class="form-control" type="text" name="settings[contact_phone]" value="<?= e($settings['contact_phone'] ?? '') ?>">
            </div>
        </div>

        <h4>Matching weights (percent, must total 100)</h4>
        <div class="form-row">
            <?php foreach (['skills'=>'Skills','keywords'=>'Keywords','education'=>'Education','experience'=>'Experience','certifications'=>'Certifications'] as $k=>$l): ?>
                <div class="form-group">
                    <label class="form-label"><?= e($l) ?></label>
                    <input class="form-control" type="number" min="0" max="100" name="settings[match_weight_<?= e($k) ?>]" value="<?= e($settings['match_weight_' . $k] ?? '0') ?>">
                </div>
            <?php endforeach; ?>
        </div>

        <h4>Limits</h4>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Max CV size (MB)</label>
                <input class="form-control" type="number" min="1" max="50" name="settings[max_cv_size_mb]" value="<?= e($settings['max_cv_size_mb'] ?? '5') ?>">
            </div>
            <div class="form-group">
                <label class="form-label">Max logo size (MB)</label>
                <input class="form-control" type="number" min="1" max="20" name="settings[max_logo_size_mb]" value="<?= e($settings['max_logo_size_mb'] ?? '2') ?>">
            </div>
        </div>

        <h4>Behaviour</h4>
        <div class="form-row">
            <div class="form-group">
                <label class="form-label">Allow company registration</label>
                <select class="form-control" name="settings[allow_company_registration]">
                    <option value="1" <?= ($settings['allow_company_registration'] ?? '1') === '1' ? 'selected' : '' ?>>Yes</option>
                    <option value="0" <?= ($settings['allow_company_registration'] ?? '1') === '0' ? 'selected' : '' ?>>No</option>
                </select>
            </div>
            <div class="form-group">
                <label class="form-label">Maintenance mode</label>
                <select class="form-control" name="settings[maintenance_mode]">
                    <option value="0" <?= ($settings['maintenance_mode'] ?? '0') === '0' ? 'selected' : '' ?>>Off</option>
                    <option value="1" <?= ($settings['maintenance_mode'] ?? '0') === '1' ? 'selected' : '' ?>>On</option>
                </select>
            </div>
        </div>

        <button type="submit" class="btn btn-primary btn-lg mt-2">Save settings</button>
    </form>

    <h4 class="mt-3">Note</h4>
    <p class="small muted">
        - The matching weights saved here are used by <code>config/constants.php</code>'s <code>MATCH_WEIGHTS</code> constant at runtime; to make runtime changes take effect immediately, you'd need to read from the settings table in <code>MatchEngine</code>. That's a Phase 10 enhancement.<br>
        - "Maintenance mode" is currently a stored flag only — the public site doesn't check it yet. Phase 10 wires it up.
    </p>
</div>

<?php render_area_footer(); ?>
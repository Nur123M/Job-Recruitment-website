<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) { flash('danger', 'Company not found.'); redirect(APP_URL . '/auth/logout.php'); }
$companyId = (int) $company['company_id'];
$errors = [];

// ---- Save profile (POST action=save) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Your session expired. Please try again.';

    $name    = clean($_POST['company_name'] ?? '');
    $industry= clean($_POST['industry'] ?? '');
    $address = clean($_POST['address'] ?? '');
    $desc    = clean($_POST['description'] ?? '');
    $website = clean($_POST['website'] ?? '');
    $phone   = clean($_POST['phone'] ?? '');

    if ($name === '' || strlen($name) < 2) $errors[] = 'Company name is required.';
    if ($industry === '') $errors[] = 'Industry is required.';
    if ($address === '') $errors[] = 'Physical address is required.';
    if ($phone !== '' && !is_valid_phone($phone)) $errors[] = 'Phone number looks invalid.';
    if ($website !== '' && !filter_var($website, FILTER_VALIDATE_URL)) $errors[] = 'Website URL looks invalid (include https://).';

    if (!$errors) {
        try {
            db()->prepare("
                UPDATE companies
                SET company_name = :n, company_industry = :i, company_address = :a,
                    company_description = :d, company_website = :w, company_phone = :p
                WHERE company_id = :c
            ")->execute([
                ':n' => $name, ':i' => $industry, ':a' => $address,
                ':d' => $desc, ':w' => $website, ':p' => $phone,
                ':c' => $companyId,
            ]);
            flash('success', 'Company profile updated.');
            redirect(APP_URL . '/company/profile.php');
        } catch (Throwable $e) {
            error_log('Company profile update failed: ' . $e->getMessage());
            $errors[] = 'Could not save changes right now.';
        }
    }
}

// ---- Logo upload (POST action=logo) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logo') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Your session expired. Please try again.';

    $file = $_FILES['logo'] ?? null;
    if (!$file || $file['error'] !== UPLOAD_ERR_OK) {
        $errors[] = 'Please choose a logo file.';
    } elseif ($file['size'] > MAX_LOGO_SIZE_BYTES) {
        $errors[] = 'Logo is too large. Max ' . (MAX_LOGO_SIZE_BYTES / 1024 / 1024) . ' MB.';
    } else {
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']) ?: '';
        if (!isset(ALLOWED_LOGO_MIMES[$mime])) {
            $errors[] = 'Only PNG, JPG or WEBP images are accepted.';
        } else {
            $ext = ALLOWED_LOGO_MIMES[$mime];
            if (!ensure_dir(LOGO_UPLOAD_PATH)) {
                $errors[] = 'Logo directory is not writable.';
            } else {
                $storedName = uuid_v4() . '.' . $ext;
                $dest = LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . $storedName;
                if (!move_uploaded_file($file['tmp_name'], $dest)) {
                    $errors[] = 'Could not save the logo file.';
                } else {
                    chmod($dest, 0644);
                    $oldLogo = $company['company_logo'] ?? null;
                    db()->prepare("UPDATE companies SET company_logo = :l WHERE company_id = :c")
                        ->execute([':l' => $storedName, ':c' => $companyId]);
                    if ($oldLogo && is_file(LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . $oldLogo)) {
                        @unlink(LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . $oldLogo);
                    }
                    flash('success', 'Logo updated.');
                    redirect(APP_URL . '/company/profile.php');
                }
            }
        }
    }
}

// ---- Logo delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'logo_delete') {
    if (csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $oldLogo = $company['company_logo'] ?? null;
        db()->prepare("UPDATE companies SET company_logo = NULL WHERE company_id = :c")
            ->execute([':c' => $companyId]);
        if ($oldLogo && is_file(LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . $oldLogo)) {
            @unlink(LOGO_UPLOAD_PATH . DIRECTORY_SEPARATOR . $oldLogo);
        }
        flash('success', 'Logo removed.');
    }
    redirect(APP_URL . '/company/profile.php');
}

// Refresh company row
$company = get_company_by_id($companyId);
$logoUrl = company_logo_url($company);

render_area_header('company', 'profile', 'Company Profile', $user);
?>

<div class="dash-grid">
    <section>
        <div class="card">
            <h3>Company logo</h3>
            <div class="flex items-center gap-3 wrap">
                <?php if ($logoUrl): ?>
                    <img src="<?= e($logoUrl) ?>" alt="" class="company-logo-lg">
                <?php else: ?>
                    <span class="avatar-circle" style="width:72px;height:72px;font-size:1.6rem;"><?= e(initials($company['company_name'])) ?></span>
                <?php endif; ?>
                <form method="post" enctype="multipart/form-data" style="flex:1;min-width:200px;">
                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="logo">
                    <input class="form-control" type="file" name="logo" accept="image/png,image/jpeg,image/webp" required>
                    <button type="submit" class="btn btn-primary btn-sm mt-1">Upload logo</button>
                </form>
                <?php if ($logoUrl): ?>
                    <form method="post" onsubmit="return confirm('Remove the logo?');">
                        <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                        <input type="hidden" name="action" value="logo_delete">
                        <button type="submit" class="btn btn-danger btn-sm">Remove</button>
                    </form>
                <?php endif; ?>
            </div>
            <p class="small muted mt-2 mb-0">PNG, JPG or WEBP · max <?= (MAX_LOGO_SIZE_BYTES / 1024 / 1024) ?> MB. Recommended 256×256.</p>
        </div>
    </section>

    <section>
        <div class="card">
            <h3>Company details</h3>
            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-left:1.1rem;">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" novalidate>
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="save">

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="company_name">Company name</label>
                        <input class="form-control" id="company_name" name="company_name" type="text" required value="<?= e($company['company_name']) ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="industry">Industry</label>
                        <input class="form-control" id="industry" name="industry" type="text" required value="<?= e($company['company_industry'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label" for="phone">Phone</label>
                        <input class="form-control" id="phone" name="phone" type="tel" value="<?= e($company['company_phone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="website">Website</label>
                        <input class="form-control" id="website" name="website" type="url" value="<?= e($company['company_website'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label" for="address">Physical address</label>
                    <input class="form-control" id="address" name="address" type="text" required value="<?= e($company['company_address'] ?? '') ?>">
                </div>

                <div class="form-group">
                    <label class="form-label" for="description">Description</label>
                    <textarea class="form-control" id="description" name="description" rows="4"><?= e($company['company_description'] ?? '') ?></textarea>
                </div>

                <button type="submit" class="btn btn-primary btn-lg">Save changes</button>
            </form>
        </div>
    </section>
</div>

<?php render_area_footer(); ?>
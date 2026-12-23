<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);
$activeCv = get_active_cv($seekerId);
$errors = [];
$analysisResult = null;

// ---- Upload ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'upload') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Your session expired. Please try again.';

    $file = $_FILES['cv'] ?? null;

    if (!$file || !isset($file['error']) || is_array($file['error'])) {
        $errors[] = 'Please choose a CV file to upload.';
    } elseif ($file['error'] !== UPLOAD_ERR_OK) {
        $map = [
            UPLOAD_ERR_INI_SIZE  => 'File is larger than the server allows.',
            UPLOAD_ERR_FORM_SIZE => 'File is too large.',
            UPLOAD_ERR_PARTIAL   => 'Upload was incomplete. Please try again.',
            UPLOAD_ERR_NO_FILE   => 'No file was uploaded.',
        ];
        $errors[] = $map[$file['error']] ?? 'Upload failed. Please try again.';
    } else {
        if ($file['size'] > MAX_CV_SIZE_BYTES) {
            $errors[] = 'File is too large. Maximum is ' . (MAX_CV_SIZE_BYTES / 1024 / 1024) . ' MB.';
        }
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']) ?: '';
        if (!isset(ALLOWED_CV_MIMES[$mime])) {
            $errors[] = 'Only PDF and DOCX files are accepted.';
        }
        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $expectedExt = ALLOWED_CV_MIMES[$mime] ?? '';
        if ($ext !== $expectedExt) {
            $errors[] = 'File extension does not match the file content.';
        }
        if (!ensure_dir(CV_UPLOAD_PATH)) {
            $errors[] = 'Upload directory is not writable.';
        }

        if (!$errors) {
            $storedName = uuid_v4() . '.' . $ext;
            $dest = CV_UPLOAD_PATH . DIRECTORY_SEPARATOR . $storedName;

            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                $errors[] = 'Could not save the uploaded file. Please try again.';
            } else {
                chmod($dest, 0640);
                try {
                    $pdo = db();
                    $pdo->beginTransaction();

                    $pdo->prepare("UPDATE cvs SET is_active = 0 WHERE seeker_id = :s AND is_active = 1")
                        ->execute([':s' => $seekerId]);

                    $pdo->prepare("
                        INSERT INTO cvs (seeker_id, cv_file_name, cv_stored_name, cv_file_type, cv_file_size, is_active)
                        VALUES (:s, :fn, :sn, :ft, :fs, 1)
                    ")->execute([
                        ':s'  => $seekerId,
                        ':fn' => $file['name'],
                        ':sn' => $storedName,
                        ':ft' => $ext,
                        ':fs' => (int) $file['size'],
                    ]);
                    $cvId = (int) $pdo->lastInsertId();

                    $pdo->prepare("INSERT INTO cv_extracted_text (cv_id, extraction_status) VALUES (:cv, 'pending')")
                        ->execute([':cv' => $cvId]);

                    $pdo->commit();

                    // ---- Run extraction immediately ----
                    $analysisResult = analyze_cv($cvId);

                    // Recalculate profile completion
                    $freshCv = get_active_cv($seekerId);
                    $freshSeeker = get_seeker_by_user((int) $user['user_id']);
                    $completion = profile_completion($user, $freshSeeker, $freshCv);
                    save_profile_completion($seekerId, $completion['percentage']);

                    if ($analysisResult['success']) {
                        flash('success', 'CV uploaded and analyzed: ' . (int) $analysisResult['skill_count'] . ' skill(s) extracted.');
                    } else {
                        flash('warning', 'CV uploaded, but text extraction failed: ' . ($analysisResult['error'] ?? 'unknown error') . ' — the CV is still saved and can be re-analyzed later.');
                    }
                    redirect(APP_URL . '/seeker/upload_cv.php');
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    @unlink($dest);
                    error_log('CV upload failed: ' . $e->getMessage());
                    $errors[] = 'Could not save your CV. Please try again.';
                }
            }
        }
    }
}

// ---- Delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    if (csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        if ($activeCv) {
            $path = CV_UPLOAD_PATH . DIRECTORY_SEPARATOR . $activeCv['cv_stored_name'];
            try {
                db()->prepare("DELETE FROM cvs WHERE cv_id = :cv AND seeker_id = :s")
                    ->execute([':cv' => (int) $activeCv['cv_id'], ':s' => $seekerId]);
                if (is_file($path)) @unlink($path);
                // Invalidate recommendations
                db()->prepare("DELETE FROM job_recommendations WHERE seeker_id = :s")->execute([':s' => $seekerId]);
                flash('success', 'CV removed.');
            } catch (Throwable $e) {
                error_log('CV delete failed: ' . $e->getMessage());
                flash('danger', 'Could not remove CV.');
            }
        }
        redirect(APP_URL . '/seeker/upload_cv.php');
    }
}

// ---- Analysis view for active CV ----
$analysis = $activeCv ? get_cv_analysis((int) $activeCv['cv_id']) : ['extraction' => null, 'skills' => []];

// History
$stmt = db()->prepare("
    SELECT c.*, cet.extraction_status, cet.extraction_error
    FROM cvs c
    LEFT JOIN cv_extracted_text cet ON cet.cv_id = c.cv_id
    WHERE c.seeker_id = :s
    ORDER BY c.uploaded_at DESC
");
$stmt->execute([':s' => $seekerId]);
$cvHistory = $stmt->fetchAll();

render_area_header('seeker', 'cv', 'My CV', $user);
?>

<div class="dash-grid">
    <!-- Active CV -->
    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3>Active CV</h3>
            <?php if ($activeCv): ?>
                <?php
                $status = $analysis['extraction']['extraction_status'] ?? $activeCv['extraction_status'] ?? 'pending';
                ?>
                <div class="cv-active">
                    <div class="flex items-center justify-between wrap gap-2">
                        <div class="flex items-center gap-2">
                            <span class="cv-icon">📄</span>
                            <div>
                                <div class="strong"><?= e($activeCv['cv_file_name']) ?></div>
                                <div class="small muted">
                                    <?= strtoupper(e($activeCv['cv_file_type'])) ?> ·
                                    <?= number_format(((int) $activeCv['cv_file_size']) / 1024, 1) ?> KB ·
                                    uploaded <?= e(time_ago($activeCv['uploaded_at'])) ?> ·
                                    <span class="badge badge-<?= e(extraction_status_color($status)) ?>"><?= e(extraction_status_label($status)) ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="flex gap-1 wrap">
                            <a href="<?= e(APP_URL) ?>/seeker/download_cv.php?id=<?= (int) $activeCv['cv_id'] ?>" class="btn btn-primary btn-sm">Download</a>
                            <form method="post" action="<?= e(APP_URL) ?>/seeker/reanalyze_cv.php" style="margin:0;">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                <button type="submit" class="btn btn-ghost btn-sm">Re-analyze</button>
                            </form>
                            <form method="post" onsubmit="return confirm('Remove this CV? This cannot be undone.');" style="margin:0;">
                                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                <input type="hidden" name="action" value="delete">
                                <button type="submit" class="btn btn-danger btn-sm">Delete</button>
                            </form>
                        </div>
                    </div>
                </div>
            <?php else: ?>
                <p class="muted">No CV uploaded yet.</p>
            <?php endif; ?>
        </div>
    </section>

    <!-- Extraction results -->
    <?php if ($activeCv): ?>
        <?php $ex = $analysis['extraction']; ?>
        <section style="grid-column: 1 / -1;">
            <div class="card">
                <h3>CV analysis</h3>
                <?php if (!$ex): ?>
                    <p class="muted small mb-0">No analysis yet.</p>
                <?php elseif ($ex['extraction_status'] === 'failed'): ?>
                    <div class="alert alert-danger">
                        <strong>Could not extract text.</strong> <?= e($ex['extraction_error'] ?? 'The PDF may be a scanned image.') ?>
                        <p class="small mb-0 mt-2">You can still apply to jobs with this CV. To enable matching, try uploading a text-based PDF or DOCX version.</p>
                    </div>
                <?php elseif ($ex['extraction_status'] === 'pending'): ?>
                    <p class="muted small mb-0">Analysis is pending. Click <strong>Re-analyze</strong> above.</p>
                <?php else: ?>
                    <!-- Skill chips -->
                    <h4>Extracted skills (<?= count($analysis['skills']) ?>)</h4>
                    <?php if (empty($analysis['skills'])): ?>
                        <p class="muted small">No skills from our taxonomy were found in your CV. Try adding a "Skills" section that uses standard names (e.g. PHP, MySQL, JavaScript, Communication).</p>
                    <?php else: ?>
                        <div class="flex wrap gap-1">
                            <?php foreach ($analysis['skills'] as $sk): ?>
                                <span class="badge badge-<?= $sk['skill_category'] === 'technical' ? 'info' : ($sk['skill_category'] === 'soft' ? 'accent' : 'soft') ?>">
                                    <?= e($sk['skill_name']) ?>
                                </span>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <?php
                    $edu = json_decode($ex['extracted_education'] ?? '[]', true) ?: [];
                    $exp = json_decode($ex['extracted_experience'] ?? '[]', true) ?: [];
                    $certs = json_decode($ex['extracted_certs'] ?? '[]', true) ?: [];
                    ?>
                    <div class="analysis-grid">
                        <div>
                            <h4>Education</h4>
                            <?php if (empty($edu['levels']) && empty($edu['institutions'])): ?>
                                <p class="muted small mb-0">None detected.</p>
                            <?php else: ?>
                                <?php if (!empty($edu['levels'])): ?>
                                    <div class="flex wrap gap-1">
                                        <?php foreach ($edu['levels'] as $lv): ?><span class="badge"><?= e($lv) ?></span><?php endforeach; ?>
                                    </div>
                                <?php endif; ?>
                                <?php if (!empty($edu['institutions'])): ?>
                                    <ul class="small mt-2">
                                        <?php foreach ($edu['institutions'] as $inst): ?><li><?= e($inst) ?></li><?php endforeach; ?>
                                    </ul>
                                <?php endif; ?>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4>Experience</h4>
                            <p class="small mb-1"><strong><?= (int) ($exp['estimated_years'] ?? 0) ?> year(s)</strong> estimated from date ranges.</p>
                            <?php if (!empty($exp['job_titles'])): ?>
                                <ul class="small">
                                    <?php foreach ($exp['job_titles'] as $t): ?><li><?= e($t) ?></li><?php endforeach; ?>
                                </ul>
                            <?php else: ?>
                                <p class="muted small mb-0">No job titles detected.</p>
                            <?php endif; ?>
                        </div>
                        <div>
                            <h4>Certifications</h4>
                            <?php if (empty($certs)): ?>
                                <p class="muted small mb-0">None detected.</p>
                            <?php else: ?>
                                <div class="flex wrap gap-1">
                                    <?php foreach ($certs as $c): ?><span class="badge badge-accent"><?= e($c) ?></span><?php endforeach; ?>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>

                    <p class="small muted mt-3 mb-0">
                        <a href="<?= e(APP_URL) ?>/seeker/cv_text.php">View extracted text →</a>
                        (<?= number_format(strlen($ex['extracted_text'] ?? '')) ?> characters)
                    </p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <!-- Upload form -->
    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3><?= $activeCv ? 'Replace your CV' : 'Upload your CV' ?></h3>
            <p class="small muted">Accepted: PDF or DOCX, up to <?= (MAX_CV_SIZE_BYTES / 1024 / 1024) ?> MB. <strong>Text-based PDFs</strong> work best; scanned image PDFs will not be analyzable.</p>
            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-left:1.1rem;">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>
            <form method="post" enctype="multipart/form-data" novalidate>
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="upload">
                <div class="form-group">
                    <label class="form-label" for="cv">Choose CV file</label>
                    <input class="form-control" id="cv" name="cv" type="file" accept=".pdf,.docx,application/pdf,application/vnd.openxmlformats-officedocument.wordprocessingml.document" required>
                </div>
                <button type="submit" class="btn btn-primary btn-lg"><?= $activeCv ? 'Replace CV' : 'Upload CV' ?></button>
            </form>
        </div>
    </section>

    <!-- History -->
    <section style="grid-column: 1 / -1;">
        <div class="card">
            <h3>Upload history</h3>
            <?php if (empty($cvHistory)): ?>
                <p class="muted small mb-0">No uploads yet.</p>
            <?php else: ?>
                <div class="table-wrap">
                    <table class="table">
                        <thead><tr><th>File</th><th>Type</th><th>Size</th><th>Uploaded</th><th>Analysis</th><th>Actions</th></tr></thead>
                        <tbody>
                            <?php foreach ($cvHistory as $cv): ?>
                                <tr>
                                    <td><?= e($cv['cv_file_name']) ?> <?= (int) $cv['is_active'] === 1 ? '<span class="badge badge-success">Active</span>' : '' ?></td>
                                    <td><?= strtoupper(e($cv['cv_file_type'])) ?></td>
                                    <td><?= number_format(((int) $cv['cv_file_size']) / 1024, 1) ?> KB</td>
                                    <td><?= e(time_ago($cv['uploaded_at'])) ?></td>
                                    <td><span class="badge badge-<?= e(extraction_status_color($cv['extraction_status'] ?? 'pending')) ?>"><?= e(extraction_status_label($cv['extraction_status'] ?? 'pending')) ?></span></td>
                                    <td>
                                        <?php if ((int) $cv['is_active'] === 1): ?>
                                            <a class="small" href="<?= e(APP_URL) ?>/seeker/download_cv.php?id=<?= (int) $cv['cv_id'] ?>">Download</a>
                                        <?php else: ?>
                                            <span class="muted small">inactive</span>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </section>
</div>

<?php render_area_footer(); ?>
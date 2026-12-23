<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('company');
$company = get_company_by_user((int) $user['user_id']);
if (!$company) redirect(APP_URL . '/auth/logout.php');
$companyId = (int) $company['company_id'];
$pdo = db();

$appId = (int) ($_GET['id'] ?? 0);
$app = application_for_company($appId, $companyId);
if (!$app) {
    flash('danger', 'Application not found.');
    redirect(APP_URL . '/company/applications.php');
}

// ---- POST actions ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
    $action = $_POST['action'] ?? '';
    try {
        if ($action === 'status') {
            $newStatus = $_POST['status'] ?? '';
            if (array_key_exists($newStatus, application_statuses())) {
                $old = $app['status'];
                $pdo->prepare("UPDATE applications SET status = :s WHERE application_id = :a")
                    ->execute([':s' => $newStatus, ':a' => $appId]);
                notify_user((int) $app['seeker_user_id'], 'Application status updated',
                    'Your application for ' . $app['job_title'] . ' is now: ' . status_label($newStatus),
                    '/seeker/applications.php', 'application');
                flash('success', 'Status changed to ' . status_label($newStatus) . '.');
            }
        } elseif ($action === 'quick' && in_array($_POST['quick_status'] ?? '', ['shortlisted','unsuccessful','under_review'], true)) {
            $newStatus = $_POST['quick_status'];
            $pdo->prepare("UPDATE applications SET status = :s WHERE application_id = :a")
                ->execute([':s' => $newStatus, ':a' => $appId]);
            notify_user((int) $app['seeker_user_id'], 'Application status updated',
                'Your application for ' . $app['job_title'] . ' is now: ' . status_label($newStatus),
                '/seeker/applications.php', 'application');
            flash('success', 'Status changed to ' . status_label($newStatus) . '.');
        } elseif ($action === 'feedback') {
            $fb = clean($_POST['feedback_text'] ?? '');
            if ($fb !== '') {
                $pdo->prepare("INSERT INTO application_feedback (application_id, company_id, feedback_text) VALUES (:a, :c, :f)")
                    ->execute([':a' => $appId, ':c' => $companyId, ':f' => $fb]);
                notify_user((int) $app['seeker_user_id'], 'New feedback on your application',
                    'Feedback from ' . $company['company_name'],
                    '/seeker/applications.php', 'feedback');
                flash('success', 'Feedback sent.');
            }
        } elseif ($action === 'schedule_interview') {
            $date = clean($_POST['interview_date'] ?? '');
            $mode = clean($_POST['interview_mode'] ?? 'video');
            $loc  = clean($_POST['interview_location'] ?? '');
            $notes= clean($_POST['interview_notes'] ?? '');
            if ($date === '' || strtotime($date) === false) {
                flash('danger', 'Please provide a valid date/time.');
            } else {
                $pdo->prepare("
                    INSERT INTO interviews (application_id, interview_date, interview_mode, interview_location, interview_notes)
                    VALUES (:a, :d, :m, :l, :n)
                ")->execute([':a' => $appId, ':d' => date('Y-m-d H:i:s', strtotime($date)), ':m' => $mode, ':l' => $loc, ':n' => $notes]);
                $pdo->prepare("UPDATE applications SET status = 'interview_scheduled' WHERE application_id = :a")
                    ->execute([':a' => $appId]);
                notify_user((int) $app['seeker_user_id'], 'Interview scheduled',
                    $app['job_title'] . ' — ' . date('M j, Y H:i', strtotime($date)),
                    '/seeker/applications.php', 'interview');
                flash('success', 'Interview scheduled and applicant notified.');
            }
        }
    } catch (Throwable $e) {
        error_log('Application view action failed: ' . $e->getMessage());
        flash('danger', 'Action failed. Please try again.');
    }
    redirect(APP_URL . '/company/application_view.php?id=' . $appId);
}

// Refresh application
$app = application_for_company($appId, $companyId);

// CV attached
$cv = null;
if (!empty($app['cv_id'])) {
    $stmt = $pdo->prepare("SELECT * FROM cvs WHERE cv_id = :cv LIMIT 1");
    $stmt->execute([':cv' => (int) $app['cv_id']]);
    $cv = $stmt->fetch();
}
if (!$cv) {
    $cv = get_active_cv((int) $app['seeker_id']);
}

$feedbacks = get_feedback_for_application($appId);
$interviews = get_interviews_for_application($appId);

// Seeker profile
$stmt = $pdo->prepare("SELECT * FROM job_seekers WHERE seeker_id = :s LIMIT 1");
$stmt->execute([':s' => (int) $app['seeker_id']]);
$seeker = $stmt->fetch();

// Seeker's skills
$seekerSkills = [];
if ($cv) {
    $stmt = $pdo->prepare("SELECT s.skill_name FROM cv_skills cs JOIN skills s ON s.skill_id = cs.skill_id WHERE cs.cv_id = :cv ORDER BY s.skill_name");
    $stmt->execute([':cv' => (int) $cv['cv_id']]);
    $seekerSkills = $stmt->fetchAll(PDO::FETCH_COLUMN);
}

render_area_header('company', 'applications', 'Application Review', $user);
?>

<div class="dash-grid">
    <section style="grid-column: 1 / -1;">
        <div class="flex items-center justify-between wrap gap-2 mb-2">
            <div>
                <h2 class="mb-0"><?= e($app['seeker_name']) ?></h2>
                <div class="muted">Applied for <?= e($app['job_title']) ?> · <?= e(time_ago($app['applied_at'])) ?></div>
            </div>
            <a href="<?= e(APP_URL) ?>/company/applications.php" class="btn btn-ghost">← All applications</a>
        </div>
    </section>

    <section style="flex: 2 1 500px; grid-column: 1 / 2;">
        <div class="card">
            <h3>Applicant profile</h3>
            <p>
                <strong>Email:</strong> <?= e($app['seeker_email']) ?><br>
                <strong>Phone:</strong> <?= e($app['seeker_phone'] ?: '—') ?><br>
                <strong>Location:</strong> <?= e($app['seeker_location'] ?: '—') ?><br>
                <strong>Headline:</strong> <?= e($app['seeker_headline'] ?: '—') ?><br>
                <strong>Education:</strong> <?= e($seeker['education_level'] ?? '—') ?><br>
                <strong>Experience:</strong> <?= (int) ($seeker['years_experience'] ?? 0) ?> years
            </p>
            <?php if (!empty($seeker['seeker_bio'])): ?>
                <h4>Bio</h4>
                <p><?= e($seeker['seeker_bio']) ?></p>
            <?php endif; ?>

            <?php if ($seekerSkills): ?>
                <h4>Skills</h4>
                <div class="flex wrap gap-1">
                    <?php foreach ($seekerSkills as $sk): ?>
                        <span class="badge"><?= e($sk) ?></span>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <div class="card mt-2">
            <h3>CV</h3>
            <?php if ($cv): ?>
                <p>
                    <strong><?= e($cv['cv_file_name']) ?></strong><br>
                    <span class="small muted"><?= strtoupper(e($cv['cv_file_type'])) ?> · <?= number_format(((int) $cv['cv_file_size']) / 1024, 1) ?> KB</span>
                </p>
                <a href="<?= e(APP_URL) ?>/company/cv_download.php?id=<?= (int) $cv['cv_id'] ?>" class="btn btn-primary btn-sm">Download CV</a>
            <?php else: ?>
                <p class="muted">No CV available.</p>
            <?php endif; ?>
        </div>

        <?php if (!empty($app['cover_letter'])): ?>
            <div class="card mt-2">
                <h3>Cover letter</h3>
                <p style="white-space: pre-line;"><?= e($app['cover_letter']) ?></p>
            </div>
        <?php endif; ?>

        <div class="card mt-2">
            <h3>Feedback history</h3>
            <?php if (empty($feedbacks)): ?>
                <p class="muted small mb-0">No feedback sent yet.</p>
            <?php else: ?>
                <?php foreach ($feedbacks as $fb): ?>
                    <div class="feedback-item">
                        <div class="small muted"><?= e(time_ago($fb['created_at'])) ?></div>
                        <div><?= e($fb['feedback_text']) ?></div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </section>

    <aside style="flex: 1 1 320px;">
        <div class="card">
            <h3>Status</h3>
            <form method="post" class="form-group">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="status">
                <select class="form-control" name="status" onchange="this.form.submit()">
                    <?php foreach (application_statuses() as $v=>$l): ?>
                        <option value="<?= e($v) ?>" <?= $app['status'] === $v ? 'selected' : '' ?>><?= e($l) ?></option>
                    <?php endforeach; ?>
                </select>
                <div class="form-hint">Changing status sends a notification to the applicant.</div>
            </form>
            <div class="muted small">Currently: <span class="badge badge-<?= e(status_color($app['status'])) ?>"><?= e(status_label($app['status'])) ?></span></div>

            <div class="flex gap-1 wrap mt-2">
                <form method="post" style="margin:0;">
                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="quick">
                    <input type="hidden" name="quick_status" value="shortlisted">
                    <button type="submit" class="btn btn-primary btn-sm">★ Shortlist</button>
                </form>
                <form method="post" style="margin:0;" onsubmit="return confirm('Reject this application?');">
                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="quick">
                    <input type="hidden" name="quick_status" value="unsuccessful">
                    <button type="submit" class="btn btn-danger btn-sm">✕ Reject</button>
                </form>
                <form method="post" style="margin:0;">
                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                    <input type="hidden" name="action" value="quick">
                    <input type="hidden" name="quick_status" value="under_review">
                    <button type="submit" class="btn btn-ghost btn-sm">Under review</button>
                </form>
            </div>
        </div>

        <div class="card mt-2">
            <h3>Send feedback</h3>
            <form method="post">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="feedback">
                <div class="form-group">
                    <textarea class="form-control" name="feedback_text" rows="4" placeholder="Share feedback about your decision..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Send feedback</button>
            </form>
        </div>

        <div class="card mt-2">
            <h3>Schedule interview</h3>
            <form method="post">
                <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                <input type="hidden" name="action" value="schedule_interview">
                <div class="form-group">
                    <label class="form-label">Date & time</label>
                    <input class="form-control" type="datetime-local" name="interview_date" required>
                </div>
                <div class="form-group">
                    <label class="form-label">Mode</label>
                    <select class="form-control" name="interview_mode">
                        <option value="video">Video</option>
                        <option value="phone">Phone</option>
                        <option value="in_person">In person</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label">Location / link</label>
                    <input class="form-control" type="text" name="interview_location" placeholder="Meeting link or address">
                </div>
                <div class="form-group">
                    <label class="form-label">Notes</label>
                    <textarea class="form-control" name="interview_notes" rows="2"></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Schedule</button>
            </form>

            <?php if ($interviews): ?>
                <h4>Existing interviews</h4>
                <?php foreach ($interviews as $iv): ?>
                    <div class="interview-card">
                        <div class="flex items-center justify-between wrap gap-1">
                            <div class="strong"><?= e(date('M j, Y H:i', strtotime($iv['interview_date']))) ?></div>
                            <span class="badge badge-<?= $iv['interview_status'] === 'proposed' ? 'warning' : ($iv['interview_status'] === 'accepted' ? 'success' : ($iv['interview_status'] === 'declined' ? 'danger' : 'soft')) ?>">
                                <?= e(ucfirst($iv['interview_status'])) ?>
                            </span>
                        </div>
                        <div class="small muted">
                            <?= e(ucwords(str_replace('_', ' ', $iv['interview_mode']))) ?>
                            <?php if ($iv['interview_location']): ?> · <?= e($iv['interview_location']) ?><?php endif; ?>
                        </div>
                        <?php if ($iv['interview_notes']): ?>
                            <div class="small" style="margin-top:.35rem;"><?= e($iv['interview_notes']) ?></div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </aside>
</div>

<?php render_area_footer(); ?>
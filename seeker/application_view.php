<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/layout.php';

$user = require_role('seeker');
$seekerId = resolve_seeker_id((int) $user['user_id']);

$appId = (int) ($_GET['id'] ?? 0);
$app = get_seeker_application($seekerId, $appId);
if (!$app) {
    flash('danger', 'Application not found.');
    redirect(APP_URL . '/seeker/applications.php');
}

$timeline = application_timeline($app);
$feedbacks = get_feedback_for_application($appId);
$interviews = get_interviews_for_application($appId);

render_area_header('seeker', 'applications', 'Application Detail', $user);
?>

<div class="card">
    <div class="flex items-center justify-between wrap gap-2 mb-2">
        <div>
            <h2 class="mb-0"><?= e($app['job_title']) ?></h2>
            <div class="muted">
                <?= e($app['company_name']) ?>
                <?php if ($app['verification_status'] === 'verified'): ?>
                    <span class="badge badge-success">Verified</span>
                <?php endif; ?>
                · <?= e($app['job_location'] ?: 'Unspecified') ?>
            </div>
        </div>
        <div class="flex gap-1 wrap">
            <a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $app['job_id'] ?>" class="btn btn-ghost btn-sm">View job</a>
            <a href="<?= e(APP_URL) ?>/seeker/applications.php" class="btn btn-ghost btn-sm">← All applications</a>
        </div>
    </div>

    <div class="flex items-center gap-2 wrap mt-2">
        <span class="badge badge-<?= e(status_color($app['status'])) ?>" style="font-size:.9rem;padding:.4rem .9rem;">
            <?= e(status_label($app['status'])) ?>
        </span>
        <span class="small muted">
            Applied <?= e(date('M j, Y', strtotime($app['applied_at']))) ?> (<?= e(time_ago($app['applied_at'])) ?>)
        </span>
    </div>

    <?php if (seeker_can_withdraw($app)): ?>
        <form method="post" action="<?= e(APP_URL) ?>/seeker/withdraw_application.php" style="margin-top:1rem;"
              onsubmit="return confirm('Withdraw your application for this job? This cannot be undone.');">
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
            <input type="hidden" name="application_id" value="<?= (int) $app['application_id'] ?>">
            <button type="submit" class="btn btn-danger btn-sm">Withdraw application</button>
        </form>
    <?php elseif ($app['status'] === 'withdrawn'): ?>
        <div class="alert alert-warning mt-2 mb-0">You withdrew this application.</div>
    <?php endif; ?>
</div>

<div class="dash-grid" style="margin-top:1.25rem;">
    <section style="flex: 2 1 500px;">
        <div class="card">
            <h3>Timeline</h3>
            <ol class="timeline">
                <?php foreach ($timeline as $ev): ?>
                    <li class="timeline-item timeline-<?= e($ev['type']) ?>">
                        <div class="timeline-dot"></div>
                        <div class="timeline-body">
                            <div class="strong"><?= e($ev['label']) ?></div>
                            <div class="small muted"><?= e(date('M j, Y H:i', strtotime($ev['when']))) ?> · <?= e(time_ago($ev['when'])) ?></div>
                            <?php if (!empty($ev['detail'])): ?>
                                <div class="small" style="margin-top:.25rem; white-space:pre-line;"><?= e($ev['detail']) ?></div>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ol>
        </div>

        <?php if ($feedbacks): ?>
            <div class="card mt-2">
                <h3>Feedback from employer</h3>
                <?php foreach ($feedbacks as $fb): ?>
                    <div class="feedback-item">
                        <div class="small muted"><?= e($fb['company_name']) ?> · <?= e(time_ago($fb['created_at'])) ?></div>
                        <div style="white-space:pre-line;"><?= e($fb['feedback_text']) ?></div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </section>

    <aside style="flex: 1 1 320px;">
        <div class="card">
            <h3>Interviews</h3>
            <?php if (empty($interviews)): ?>
                <p class="muted small mb-0">No interviews scheduled yet.</p>
            <?php else: ?>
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
                            <?php if ($iv['interview_location']): ?>
                                · <?= e($iv['interview_location']) ?>
                            <?php endif; ?>
                        </div>
                        <?php if ($iv['interview_notes']): ?>
                            <div class="small" style="margin-top:.4rem;"><?= e($iv['interview_notes']) ?></div>
                        <?php endif; ?>

                        <?php if ($iv['interview_status'] === 'proposed'): ?>
                            <div class="flex gap-1 mt-2">
                                <form method="post" action="<?= e(APP_URL) ?>/seeker/interview_response.php" style="margin:0;">
                                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="interview_id" value="<?= (int) $iv['interview_id'] ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $app['application_id'] ?>">
                                    <input type="hidden" name="response" value="accept">
                                    <button type="submit" class="btn btn-primary btn-sm">Accept</button>
                                </form>
                                <form method="post" action="<?= e(APP_URL) ?>/seeker/interview_response.php" style="margin:0;"
                                      onsubmit="return confirm('Decline this interview?');">
                                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                                    <input type="hidden" name="interview_id" value="<?= (int) $iv['interview_id'] ?>">
                                    <input type="hidden" name="application_id" value="<?= (int) $app['application_id'] ?>">
                                    <input type="hidden" name="response" value="decline">
                                    <button type="submit" class="btn btn-ghost btn-sm">Decline</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="card mt-2">
            <h3>Application summary</h3>
            <ul class="small" style="list-style:none;padding:0;margin:0;">
                <li class="mb-2"><span class="muted">Application ID</span><br>#<?= (int) $app['application_id'] ?></li>
                <li class="mb-2"><span class="muted">Job</span><br><a href="<?= e(APP_URL) ?>/job_details.php?id=<?= (int) $app['job_id'] ?>"><?= e($app['job_title']) ?></a></li>
                <li class="mb-2"><span class="muted">Company</span><br><?= e($app['company_name']) ?></li>
                <li class="mb-2"><span class="muted">Applied</span><br><?= e(date('M j, Y', strtotime($app['applied_at']))) ?></li>
                <li><span class="muted">Last update</span><br><?= e(date('M j, Y', strtotime($app['updated_at']))) ?></li>
            </ul>
        </div>

        <?php if (!empty($app['cover_letter'])): ?>
            <div class="card mt-2">
                <h3>Your cover letter</h3>
                <p class="small" style="white-space:pre-line;"><?= e($app['cover_letter']) ?></p>
            </div>
        <?php endif; ?>
    </aside>
</div>

<?php render_area_footer(); ?>
<?php
require_once __DIR__ . '/config/constants.php';
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';
require_once __DIR__ . '/includes/auth.php';

$pageTitle = 'Contact';
$errors = [];
$sent = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) $errors[] = 'Your session expired. Please try again.';

    $name    = clean($_POST['name'] ?? '');
    $email   = strtolower(clean($_POST['email'] ?? ''));
    $subject = clean($_POST['subject'] ?? '');
    $message = clean($_POST['message'] ?? '');

    if ($name === '' || strlen($name) < 2) $errors[] = 'Please enter your name.';
    if (!is_valid_email($email)) $errors[] = 'Please enter a valid email address.';
    if ($subject === '') $errors[] = 'Please enter a subject.';
    if ($message === '' || strlen($message) < 10) $errors[] = 'Please write a slightly longer message.';
    if (strlen($message) > 5000) $errors[] = 'Message is too long (max 5000 chars).';

    if (!rate_limit('contact', 3, 3600)) {
        $errors[] = 'You have sent too many messages recently. Please try again later.';
    }

    if (!$errors) {
        // Log email to admin (best-effort). Uses the email_log table + sends via mailer if enabled.
        require_once __DIR__ . '/includes/mailer.php';
        $adminEmail = setting('contact_email', 'support@jobmatch.local');
        $body = "New contact message\n\nName: $name\nEmail: $email\nSubject: $subject\n\n$message";
        send_email($adminEmail, "[Contact] $subject", $body);
        $sent = true;
    }
}

require_once __DIR__ . '/includes/header.php';
?>

<section class="section">
    <div class="container" style="max-width:680px;">
        <h1>Contact us</h1>
        <p class="muted">Questions, feedback, or partnership enquiries — we'd love to hear from you.</p>

        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if ($sent): ?>
            <div class="alert alert-success">
                <strong>Thanks, your message has been sent.</strong> We'll get back to you at the email address you provided.
            </div>
        <?php else: ?>
            <?php if ($errors): ?>
                <div class="alert alert-danger">
                    <ul style="margin:0;padding-left:1.1rem;">
                        <?php foreach ($errors as $err): ?><li><?= e($err) ?></li><?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <div class="card">
                <form method="post" novalidate>
                    <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">
                    <div class="form-row">
                        <div class="form-group">
                            <label class="form-label" for="name">Your name</label>
                            <input class="form-control" id="name" name="name" type="text" required value="<?= e($_POST['name'] ?? '') ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="email">Email</label>
                            <input class="form-control" id="email" name="email" type="email" required value="<?= e($_POST['email'] ?? '') ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="subject">Subject</label>
                        <input class="form-control" id="subject" name="subject" type="text" required value="<?= e($_POST['subject'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="message">Message</label>
                        <textarea class="form-control" id="message" name="message" rows="6" required placeholder="How can we help?"><?= e($_POST['message'] ?? '') ?></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary btn-lg">Send message</button>
                </form>
            </div>
        <?php endif; ?>

        <div class="card mt-2">
            <h3>Other ways to reach us</h3>
            <p class="small">
                <strong>Email:</strong> <a href="mailto:<?= e(setting('contact_email', 'support@jobmatch.local')) ?>"><?= e(setting('contact_email', 'support@jobmatch.local')) ?></a><br>
                <strong>Phone:</strong> <?= e(setting('contact_phone', '+254 700 000 000')) ?>
            </p>
        </div>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
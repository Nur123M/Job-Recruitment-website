<?php
require_once __DIR__ . '/../config/constants.php';
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/auth.php';

// If already logged in, go to dashboard
if (current_user()) {
    redirect(dashboard_url_for_role(current_user()['user_role']));
}

$errors = [];
$pageTitle = 'Create Job Seeker Account';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!csrf_verify($_POST[CSRF_TOKEN_NAME] ?? null)) {
        $errors[] = 'Your session expired. Please try again.';
    }

    $name     = clean($_POST['full_name'] ?? '');
    $email    = strtolower(clean($_POST['email'] ?? ''));
    $phone    = clean($_POST['phone'] ?? '');
    $location = clean($_POST['location'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirm  = (string) ($_POST['confirm_password'] ?? '');

    set_old([
        'full_name' => $name,
        'email'     => $email,
        'phone'     => $phone,
        'location'  => $location,
    ]);

    if ($name === '' || strlen($name) < 2) {
        $errors[] = 'Please enter your full name.';
    }
    if (!is_valid_email($email)) {
        $errors[] = 'Please enter a valid email address.';
    }
    if ($phone !== '' && !is_valid_phone($phone)) {
        $errors[] = 'Please enter a valid phone number.';
    }
    if ($location === '') {
        $errors[] = 'Please enter your location.';
    }
    if ($pwErr = validate_password($password)) {
        $errors[] = $pwErr;
    }
    if ($password !== $confirm) {
        $errors[] = 'Passwords do not match.';
    }

    if (!$errors) {
        if (find_user_by_email($email)) {
            $errors[] = 'An account with that email already exists.';
        } else {
            try {
                $pdo = db();
                $pdo->beginTransaction();

                $stmt = $pdo->prepare("
                    INSERT INTO users (user_name, user_email, user_phone, user_password, user_role, user_location, is_active)
                    VALUES (:name, :email, :phone, :password, 'seeker', :location, 1)
                ");
                $stmt->execute([
                    ':name'     => $name,
                    ':email'    => $email,
                    ':phone'    => $phone,
                    ':password' => password_hash($password, PASSWORD_DEFAULT),
                    ':location' => $location,
                ]);
                $userId = (int) $pdo->lastInsertId();

                $pdo->prepare("
                    INSERT INTO job_seekers (user_id, seeker_location)
                    VALUES (:uid, :loc)
                ")->execute([':uid' => $userId, ':loc' => $location]);

                $pdo->commit();

                clear_old();
                login_user([
                    'user_id'    => $userId,
                    'user_name'  => $name,
                    'user_email' => $email,
                    'user_role'  => 'seeker',
                ]);
                flash('success', 'Welcome to JobMatch! Your account has been created.');
                redirect(APP_URL . '/seeker/dashboard.php');

            } catch (Throwable $e) {
                if (isset($pdo) && $pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                error_log('Seeker registration failed: ' . $e->getMessage());
                $errors[] = 'We could not create your account right now. Please try again.';
            }
        }
    }
}

require_once __DIR__ . '/../includes/header.php';
?>

<section class="auth-wrap">
    <div class="auth-card">
        <h1>Create your job seeker account</h1>
        <p class="muted">Free forever. Upload your CV once and get matched to real opportunities.</p>

        <?php foreach (get_flashes() as $f): ?>
            <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['message']) ?></div>
        <?php endforeach; ?>

        <?php if ($errors): ?>
            <div class="alert alert-danger">
                <strong>Please fix the following:</strong>
                <ul style="margin:.5rem 0 0;padding-left:1.1rem;">
                    <?php foreach ($errors as $err): ?>
                        <li><?= e($err) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <form method="post" novalidate>
            <input type="hidden" name="<?= e(CSRF_TOKEN_NAME) ?>" value="<?= e(csrf_token()) ?>">

            <div class="form-group">
                <label class="form-label" for="full_name">Full name</label>
                <input class="form-control" id="full_name" name="full_name" type="text" required
                       value="<?= e(old('full_name')) ?>" placeholder="e.g. Jane Wanjiku">
            </div>

            <div class="form-group">
                <label class="form-label" for="email">Email address</label>
                <input class="form-control" id="email" name="email" type="email" required
                       value="<?= e(old('email')) ?>" placeholder="you@example.com">
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="phone">Phone number</label>
                    <input class="form-control" id="phone" name="phone" type="tel"
                           value="<?= e(old('phone')) ?>" placeholder="07XXXXXXXX">
                </div>
                <div class="form-group">
                    <label class="form-label" for="location">Location</label>
                    <input class="form-control" id="location" name="location" type="text" required
                           value="<?= e(old('location')) ?>" placeholder="City, Country">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label class="form-label" for="password">Password</label>
                    <input class="form-control" id="password" name="password" type="password" required
                           placeholder="At least 8 characters">
                    <div class="form-hint">Must contain a letter and a number.</div>
                </div>
                <div class="form-group">
                    <label class="form-label" for="confirm_password">Confirm password</label>
                    <input class="form-control" id="confirm_password" name="confirm_password" type="password" required>
                </div>
            </div>

            <button type="submit" class="btn btn-primary btn-block btn-lg">Create account</button>
        </form>

        <p class="small muted text-center mt-3 mb-0">
            Already have an account? <a href="<?= e(APP_URL) ?>/auth/login.php">Log in</a>
            &nbsp;·&nbsp; Hiring? <a href="<?= e(APP_URL) ?>/auth/company_register.php">Register a company</a>
        </p>
    </div>
</section>

<?php
clear_old();
require_once __DIR__ . '/../includes/footer.php';